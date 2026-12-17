<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HelpBotAlias;
use App\Models\HelpBotQuestion;
use App\Services\HelpBot\ArabicText;
use App\Services\HelpBot\HelpBot;
use App\Services\HelpBot\KnowledgeBase;
use App\Services\HelpBot\MenuMap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class HelpBotPageController extends Controller
{
    protected const FILTERS = ['pending', 'unhelpful', 'answered', 'resolved', 'ignored', 'all'];

    public function __construct(protected HelpBot $bot)
    {
    }

    public function index(Request $request): Response
    {
        $filter = in_array($request->query('filter'), self::FILTERS, true) ? $request->query('filter') : 'pending';
        $search = trim((string) $request->query('q', ''));
        $page = max(1, (int) $request->integer('page', 1));

        return Inertia::render('admin/help-bot/Index', [
            'filter' => $filter,
            'search' => $search,
            'stats' => fn() => $this->stats(),
            'questions' => fn() => $this->questions($filter, $search, $page),
            'aliases' => fn() => HelpBotAlias::with('creator:id,name')->latest()->limit(100)->get()->map(fn(HelpBotAlias $alias) => [
                'id' => $alias->id,
                'question' => $alias->question,
                'doc_id' => $alias->doc_id,
                'doc_title' => $alias->doc_title,
                'creator' => $alias->creator?->name,
                'date' => $alias->created_at?->format('Y-m-d'),
            ]),
        ]);
    }

    public function topics(Request $request): JsonResponse
    {
        $query = mb_substr(trim((string) $request->query('q', '')), 0, 150);

        return response()->json($query === '' ? [] : $this->bot->topics($query, $request->user()));
    }

    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate(['question' => ['required', 'string', 'max:500'], 'area' => ['nullable', 'in:' . MenuMap::AREA]]);

        return response()->json($this->bot->ask($data['question'], $request->user(), $data['area'] ?? MenuMap::AREA));
    }

    public function storeAlias(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'max:500'],
            'doc_id' => ['required', 'string', 'max:120'],
        ]);

        $doc = $this->bot->doc($data['doc_id']);
        abort_unless($doc, 422, 'الموضوع غير موجود');

        HelpBotAlias::updateOrCreate(
            ['normalized' => ArabicText::normalize($data['question'])],
            ['question' => $data['question'], 'doc_id' => $doc['id'], 'doc_title' => $doc['title'], 'created_by' => $request->user()->id],
        );

        $this->markSimilar($data['question'], 'resolved');

        return back()->with('success', 'تم تعليم المساعد هذا السؤال');
    }

    public function destroyAlias(HelpBotAlias $alias): RedirectResponse
    {
        $alias->delete();

        return back()->with('success', 'تم الحذف');
    }

    public function ignore(HelpBotQuestion $question): RedirectResponse
    {
        $this->markSimilar($question->question, 'ignored');

        return back()->with('success', 'تم التجاهل');
    }

    public function rebuild(KnowledgeBase $base): RedirectResponse
    {
        $base->forget();
        $data = $base->rebuild();

        return back()->with('success', 'تم تحديث معرفة المساعد (' . count($data['docs']) . ' موضوع)');
    }

    protected function markSimilar(string $question, string $status): void
    {
        $normalized = ArabicText::normalize($question);

        HelpBotQuestion::query()
            ->whereIn('status', ['pending', 'answered'])
            ->get(['id', 'question'])
            ->filter(fn(HelpBotQuestion $row) => ArabicText::normalize($row->question) === $normalized)
            ->each(fn(HelpBotQuestion $row) => $row->update(['status' => $status]));
    }

    protected function stats(): array
    {
        $total = HelpBotQuestion::count();
        $answered = HelpBotQuestion::where('answered', true)->count();
        $rated = HelpBotQuestion::whereNotNull('helpful')->count();
        $helpful = HelpBotQuestion::where('helpful', true)->count();

        return [
            'total' => $total,
            'answered_rate' => $total ? round($answered / $total * 100) : 0,
            'pending' => HelpBotQuestion::where('status', 'pending')->count(),
            'unhelpful' => HelpBotQuestion::where('helpful', false)->whereNotIn('status', ['resolved', 'ignored'])->count(),
            'satisfaction' => $rated ? round($helpful / $rated * 100) : null,
            'aliases' => HelpBotAlias::count(),
            'topics' => count(app(KnowledgeBase::class)->get()['docs']),
        ];
    }

    protected function questions(string $filter, string $search, int $page): array
    {
        $query = HelpBotQuestion::query()->with('user:id,name')->latest();

        match ($filter) {
            'pending' => $query->where('status', 'pending'),
            'unhelpful' => $query->where('helpful', false)->whereNotIn('status', ['resolved', 'ignored']),
            'answered' => $query->where('status', 'answered'),
            'resolved' => $query->where('status', 'resolved'),
            'ignored' => $query->where('status', 'ignored'),
            default => null,
        };

        if ($search !== '') {
            $query->where('question', 'like', '%' . $search . '%');
        }

        $rows = $query->limit(5000)->get();

        $groups = $rows->groupBy(fn(HelpBotQuestion $row) => ArabicText::normalize($row->question))->map(function ($items) {
            $first = $items->first();

            return [
                'id' => $first->id,
                'question' => $first->question,
                'count' => $items->count(),
                'answer_title' => $first->answer_title,
                'doc_id' => $first->doc_id,
                'status' => $first->status,
                'helpful' => $first->helpful,
                'area' => $first->area,
                'user' => $first->user?->name,
                'date' => $first->created_at?->format('Y-m-d H:i'),
            ];
        })->sortByDesc('count')->values();

        $paginator = new LengthAwarePaginator($groups->forPage($page, 20)->values(), $groups->count(), 20, $page);

        return [
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
            ],
        ];
    }
}
