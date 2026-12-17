<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\HelpBotQuestion;
use App\Services\HelpBot\HelpBot;
use App\Services\HelpBot\MenuMap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class HelpBotController extends Controller
{
    public function __construct(protected HelpBot $bot)
    {
    }

    public function welcome(Request $request): JsonResponse
    {
        return response()->json($this->bot->welcome($request->user(), $this->area($request), $this->page($request)));
    }

    public function typeahead(Request $request): JsonResponse
    {
        $query = mb_substr((string) $request->query('q', ''), 0, 120);

        return response()->json($this->bot->typeahead($query, $request->user(), $this->area($request)));
    }

    public function browse(Request $request): JsonResponse
    {
        return response()->json($this->bot->browse($request->user(), $this->area($request)));
    }

    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate([
            'question' => ['required_without:doc', 'nullable', 'string', 'max:500'],
            'doc' => ['nullable', 'string', 'max:120'],
            'context' => ['nullable', 'string', 'max:120'],
            'area' => ['nullable', 'string', 'max:20'],
            'page' => ['nullable', 'string', 'max:150'],
            'period' => ['nullable', 'string', 'in:' . implode(',', \App\Services\HelpBot\Data\Period::PRESETS)],
            'action' => ['nullable', 'array'],
            'action.kind' => ['nullable', 'string', 'in:client'],
            'value' => ['nullable', 'string', 'max:120'],
            'start' => ['nullable', 'array'],
            'start.kind' => ['required_with:start', 'string', 'in:client'],
        ]);

        $area = $this->area($request);
        $page = $this->page($request);
        $user = $request->user();
        $actions = app(\App\Services\HelpBot\Actions\ActionManager::class);
        $question = (string) ($data['question'] ?? '');

        $data['action'] = is_array($request->input('action')) ? $request->input('action') : null;
        $data['start'] = is_array($request->input('start')) ? $request->input('start') : null;

        if (!empty($data['start'])) {
            return response()->json(($actions->start($data['start']['kind'], '', $user) ?? []) + ['log_id' => null]);
        }

        if (!empty($data['action']['kind']) && empty($data['value']) && ($kind = $actions->detect($question))) {
            return response()->json(($actions->start($kind, $question, $user) ?? []) + ['log_id' => null]);
        }

        if (!empty($data['action']['kind'])) {
            $answer = $actions->handle($data['action'], $question, $data['value'] ?? null, $user);
            if ($answer && !isset($answer['__pass'])) {
                return response()->json($answer + ['log_id' => null]);
            }
        }

        $paused = !empty($data['action']['kind']) ? $data['action'] : null;

        if (empty($data['doc']) && ($kind = $actions->detect($question))) {
            $answer = $actions->start($kind, $question, $user);
            $answer['log_id'] = $this->log($question, $area, $page, null, $answer + ['doc_id' => 'action:' . $kind, 'score' => null], $user->id);

            return response()->json($answer);
        }

        if (!empty($data['doc'])) {
            $answer = $this->bot->show($data['doc'], $user, $area, $data['period'] ?? null) ??$this->bot->ask((string) ($data['question'] ?? ''), $user, $area, $page);

            return response()->json($answer + ['log_id' => null]);
        }

        $answer = $this->bot->ask((string) $data['question'], $user, $area, $page, $data['context'] ?? null);
        if ($paused) {
            $answer['resume'] = ['action' => $paused, 'label' => 'متابعة إضافة العميل'];
        }
        $answer['log_id'] = $this->log((string) $data['question'], $area, $page, $data['context'] ?? null, $answer, $user->id);

        return response()->json($answer);
    }

    public function feedback(Request $request, int $log): JsonResponse
    {
        $data = $request->validate(['helpful' => ['required', 'boolean']]);

        if (Schema::hasTable('help_bot_questions')) {
            HelpBotQuestion::where('id', $log)->where('user_id', $request->user()->id)->update(['helpful' => $data['helpful']]);
        }

        return response()->json(['ok' => true]);
    }

    protected function log(string $question, ?string $area, ?string $page, ?string $context, array $answer, int $userId): ?int
    {
        if (!Schema::hasTable('help_bot_questions') || $answer['type'] === 'chat') {
            return null;
        }

        return HelpBotQuestion::create([
            'user_id' => $userId,
            'question' => mb_substr($question, 0, 500),
            'area' => $area,
            'page' => $page,
            'doc_id' => $answer['doc_id'],
            'context_doc' => $context,
            'answer_title' => mb_substr((string) $answer['title'], 0, 250),
            'answered' => in_array($answer['type'], ['answer', 'data', 'table', 'action'], true),
            'status' => in_array($answer['type'], ['answer', 'data', 'table', 'action'], true) ? 'answered' : 'pending',
            'score' => $answer['score'],
        ])->id;
    }

    protected function area(Request $request): ?string
    {
        $area = $request->input('area');

        return $area === MenuMap::AREA ? $area : null;
    }

    protected function page(Request $request): ?string
    {
        $page = $request->input('page');

        return is_string($page) && preg_match('/^[\w.\-]{1,150}$/', $page) ? $page : null;
    }
}
