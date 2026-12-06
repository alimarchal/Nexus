<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\WorkflowException;
use App\Models\AccountOpeningRequest;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowObservation;
use App\Models\WorkflowObservationReply;
use App\Services\Workflow\ObservationService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Field observations on one account opening request: raise (a private draft until the next action), edit or delete a
 * draft, answer with files (branch), close or reopen (desk), and open a reply's file. The service decides who may do
 * what; a refusal comes back as a message on the request page.
 */
class AccountOpeningObservationController extends Controller implements HasMiddleware
{
    public function __construct(private readonly ObservationService $observations) {}

    public static function middleware(): array
    {
        return [new Middleware('permission:view account openings')];
    }

    public function store(Request $request, AccountOpeningRequest $accountOpeningRequest): RedirectResponse
    {
        $instance = $this->instanceOf($accountOpeningRequest, $request->user());
        $data = $request->validate([
            'field_key' => ['nullable', 'string', 'max:150'],
            'field_label' => ['nullable', 'string', 'max:190'],
            'section' => ['nullable', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:2000'],
        ], ['body.required' => 'Write the observation.']);

        return $this->run($accountOpeningRequest, 'Observation saved. It goes out with your next action.', fn () => $this->observations->raise($instance, $request->user(), $data));
    }

    public function update(Request $request, AccountOpeningRequest $accountOpeningRequest, int $observation): RedirectResponse
    {
        $found = $this->observationOf($accountOpeningRequest, $request->user(), $observation);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']], ['body.required' => 'Write the observation.']);

        return $this->run($accountOpeningRequest, 'Observation updated.', fn () => $this->observations->updateDraft($found, $request->user(), $data));
    }

    public function destroy(Request $request, AccountOpeningRequest $accountOpeningRequest, int $observation): RedirectResponse
    {
        $found = $this->observationOf($accountOpeningRequest, $request->user(), $observation);

        return $this->run($accountOpeningRequest, 'Observation deleted.', fn () => $this->observations->deleteDraft($found, $request->user()));
    }

    public function reply(Request $request, AccountOpeningRequest $accountOpeningRequest, int $observation): RedirectResponse
    {
        $found = $this->observationOf($accountOpeningRequest, $request->user(), $observation);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'files' => ['nullable', 'array', 'max:'.ObservationService::MAX_FILES],
            'files.*' => ['file', 'mimes:'.implode(',', ObservationService::FILE_TYPES), 'max:'.ObservationService::MAX_FILE_KB],
        ], ['body.required' => 'Write the answer.']);

        return $this->run($accountOpeningRequest, 'Answer saved.', fn () => $this->observations->reply($found, $request->user(), $data['body'], $request->file('files', [])));
    }

    public function close(Request $request, AccountOpeningRequest $accountOpeningRequest, int $observation): RedirectResponse
    {
        $found = $this->observationOf($accountOpeningRequest, $request->user(), $observation);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:2000']])['note'] ?? null;

        return $this->run($accountOpeningRequest, 'Observation closed.', fn () => $this->observations->close($found, $request->user(), $note));
    }

    public function reopen(Request $request, AccountOpeningRequest $accountOpeningRequest, int $observation): RedirectResponse
    {
        $found = $this->observationOf($accountOpeningRequest, $request->user(), $observation);
        $note = $request->validate(['note' => ['required', 'string', 'max:2000']], ['note.required' => 'Say why the observation is reopened.'])['note'];

        return $this->run($accountOpeningRequest, 'Observation reopened.', fn () => $this->observations->reopen($found, $request->user(), $note));
    }

    /** A file attached to an answer, from the private disk, for whoever may see the request. */
    public function attachment(Request $request, AccountOpeningRequest $accountOpeningRequest, int $media): StreamedResponse
    {
        $instance = $this->instanceOf($accountOpeningRequest, $request->user());

        $file = Media::query()
            ->whereKey($media)
            ->where('model_type', (new WorkflowObservationReply)->getMorphClass())
            ->where('collection_name', WorkflowObservationReply::COLLECTION)
            ->whereIn('model_id', WorkflowObservationReply::query()->whereIn('observation_id', WorkflowObservation::query()->where('instance_id', $instance->id)->select('id'))->select('id'))
            ->firstOrFail();

        return Storage::disk($file->disk)->response($file->getPathRelativeToRoot(), $file->getCustomProperty('original_filename', $file->file_name));
    }

    private function instanceOf(AccountOpeningRequest $accountOpeningRequest, User $user): WorkflowInstance
    {
        abort_unless(AccountOpeningRequest::visibleTo($user)->whereKey($accountOpeningRequest->id)->exists(), 404);

        return WorkflowInstance::query()->whereKey($accountOpeningRequest->workflow_instance_id)->firstOrFail();
    }

    private function observationOf(AccountOpeningRequest $accountOpeningRequest, User $user, int $observation): WorkflowObservation
    {
        $instance = $this->instanceOf($accountOpeningRequest, $user);

        return WorkflowObservation::query()->where('instance_id', $instance->id)->whereKey($observation)->firstOrFail();
    }

    private function run(AccountOpeningRequest $accountOpeningRequest, string $success, Closure $action): RedirectResponse
    {
        try {
            $action();
        } catch (WorkflowException $exception) {
            return redirect()->route('account-openings.show', $accountOpeningRequest)->with('error', $exception->getMessage());
        }

        return redirect()->route('account-openings.show', $accountOpeningRequest)->with('success', $success);
    }
}
