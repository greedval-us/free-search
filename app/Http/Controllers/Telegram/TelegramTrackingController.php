<?php

namespace App\Http\Controllers\Telegram;

use App\Http\Controllers\Controller;
use App\Http\Requests\Telegram\TelegramTrackingRequest;
use App\Modules\Telegram\Tracking\TrackingCapacity;
use App\Modules\Telegram\Tracking\TrackingConfig;
use App\Modules\Telegram\Tracking\TrackingOperations;
use App\Modules\Telegram\Tracking\TrackingPresenter;
use App\Modules\Telegram\Tracking\TrackingReports;
use App\Modules\Telegram\Tracking\TrackingService;
use App\Support\Http\DocumentResponseHeaders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

final class TelegramTrackingController extends Controller
{
    public function __construct(
        private readonly TrackingConfig $config,
        private readonly TrackingService $service,
        private readonly TrackingReports $reports,
        private readonly TrackingPresenter $presenter,
        private readonly TrackingOperations $operations,
    ) {}

    public function index(Request $request, TrackingCapacity $capacity): JsonResponse
    {
        $usage = $capacity->forUser($request->user());
        $query = $this->reports->available($request->user()->id);
        $tasks = $query->with('sources')->withCount('messages')->latest('id')->simplePaginate($this->config->integer('list_page_size'));

        return response()->json([
            'ok' => true,
            'items' => collect($tasks->items())->map($this->presenter->task(...)),
            'has_more' => $tasks->hasMorePages(),
            ...$usage,
            ...$this->presenter->limits(),
        ]);
    }

    public function validateGroups(TelegramTrackingRequest $request): JsonResponse
    {
        if ($request->header('Prefer') === 'respond-async') {
            return $this->enqueue($request, create: false);
        }

        return response()->json(['ok' => true, 'groups' => $this->service->validateGroups($request->validated('groups'))]);
    }

    public function store(TelegramTrackingRequest $request): JsonResponse
    {
        if ($request->header('Prefer') === 'respond-async') {
            return $this->enqueue($request, create: true);
        }
        $task = $this->service->create($request->user(), $request->validated());

        return response()->json(['ok' => true, 'id' => $task->id], 201);
    }

    public function status(Request $request, string $operation): JsonResponse
    {
        $state = $this->operations->status($request->user()->id, $operation);

        return response()->json(['ok' => true, ...$state], isset($state['pending']) ? 202 : 200)
            ->header('Cache-Control', 'private, no-store');
    }

    private function enqueue(TelegramTrackingRequest $request, bool $create): JsonResponse
    {
        $id = $this->operations->start($request->user(), $request->validated(), $create);
        $url = route('telegram.tracking.status', ['operation' => $id], absolute: false);

        return response()->json([
            'ok' => true,
            'status_url' => $url,
            'timeout_seconds' => $this->config->integer('validation_timeout_seconds'),
        ], 202)->header('Location', $url)->header('Preference-Applied', 'respond-async');
    }

    public function change(TelegramTrackingRequest $request, int $tracking): JsonResponse
    {
        $this->service->change($request->user(), $tracking, $request->validated('action'), $request->boolean('notify_bot'));

        return response()->json(['ok' => true]);
    }

    public function messages(Request $request, int $tracking): JsonResponse
    {
        $task = $this->reports->available($request->user()->id)->findOrFail($tracking);
        $items = $task->messages()->with('source')->latest('id')->simplePaginate($this->config->integer('message_page_size'));

        return response()->json([
            'ok' => true,
            'items' => collect($items->items())->map(TrackingPresenter::message(...)),
            'has_more' => $items->hasMorePages(),
        ]);
    }

    public function download(Request $request, int $tracking, string $format): Response
    {
        abort_unless(in_array($format, TrackingReports::FORMATS, true), 404);
        $locale = $request->query('locale', app()->getLocale());
        if (in_array($locale, ['ru', 'en'], true)) {
            app()->setLocale($locale);
        }
        $task = $this->reports->available($request->user()->id)->findOrFail($tracking);
        $filename = 'telegram-tracking-'.$task->id.'.'.$format;

        if ($format === 'xlsx') {
            return Excel::download($this->reports->workbook($task), $filename, headers: DocumentResponseHeaders::download());
        }

        return response()->streamDownload(function () use ($task): void {
            foreach ($this->reports->json($task) as $chunk) {
                echo $chunk;
            }
        }, $filename, [...DocumentResponseHeaders::download(), 'Content-Type' => 'application/json; charset=UTF-8']);
    }
}
