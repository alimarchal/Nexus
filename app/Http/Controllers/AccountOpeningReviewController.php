<?php

namespace App\Http\Controllers;

use App\Exceptions\AccountOpeningWorkflowException;
use App\Models\AccountOpeningComment;
use App\Models\AccountOpeningReferral;
use App\Models\AccountOpeningRequest;
use App\Services\AccountOpeningReview;
use App\Support\BankTime;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Sending an account opening request for review (Compliance, Risk ...), the reviewer's field-level comments and the
 * "Reviews" inbox. Reviewers only comment; see App\Services\AccountOpeningReview for the rules.
 */
class AccountOpeningReviewController extends Controller implements HasMiddleware
{
    public function __construct(private readonly AccountOpeningReview $review) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:forward account openings|comment account openings', only: ['inbox', 'forward', 'returnBack']),
            new Middleware('permission:forward account openings', only: ['refer']),
            new Middleware('permission:comment account openings', only: ['saveComment', 'deleteComment', 'submitComments']),
            new Middleware('permission:view account openings', only: ['comments', 'recall', 'resolveComment']),
        ];
    }

    /** Requests waiting on me (or my division) and the ones I sent. */
    public function inbox(Request $request): View
    {
        $user = $request->user();
        $withMe = fn (Builder $q) => $q->where('to_user_id', $user->id)
            ->when($user->division_id, fn (Builder $q) => $q->orWhere(fn (Builder $d) => $d->whereNull('to_user_id')->where('to_division_id', $user->division_id)));
        $relations = ['accountOpeningRequest.branch:id,code,name', 'accountOpeningRequest.account:id,title_of_account', 'fromUser:id,name', 'fromDivision:id,name,short_name', 'toUser:id,name', 'toDivision:id,name,short_name'];

        $tab = in_array($request->query('tab'), ['waiting', 'sent', 'done'], true) ? $request->query('tab') : 'waiting';
        $query = AccountOpeningReferral::query()->with($relations)->withCount(['comments'])->latest();
        $query = match ($tab) {
            'waiting' => $query->where('status', 'open')->where($withMe),
            'sent' => $query->where('from_user_id', $user->id),
            'done' => $query->where('status', '!=', 'open')->where($withMe),
        };

        return view('account-openings.reviews', [
            'tab' => $tab,
            'referrals' => $query->paginate(25)->withQueryString(),
            'counts' => [
                'waiting' => AccountOpeningReferral::query()->where('status', 'open')->where($withMe)->count(),
                'sent' => AccountOpeningReferral::query()->where('from_user_id', $user->id)->count(),
                'done' => AccountOpeningReferral::query()->where('status', '!=', 'open')->where($withMe)->count(),
            ],
        ]);
    }

    public function refer(Request $request, AccountOpeningRequest $accountOpeningRequest): RedirectResponse
    {
        $this->authorizeVisibility($accountOpeningRequest);

        return $this->attempt(fn () => $this->review->refer($accountOpeningRequest, $request->user(), $this->referralData($request)),
            fn (AccountOpeningReferral $r) => 'Sent to '.$r->recipientName().' for review. The request is on hold until it comes back.');
    }

    public function forward(Request $request, AccountOpeningRequest $accountOpeningRequest, AccountOpeningReferral $referral): RedirectResponse
    {
        $this->authorizeReferral($accountOpeningRequest, $referral);
        $data = $this->referralData($request) + $request->validate(['note' => ['nullable', 'string', 'max:2000']]);

        return $this->attempt(fn () => $this->review->forward($referral, $request->user(), $data),
            fn (AccountOpeningReferral $r) => 'Forwarded to '.$r->recipientName().'.', toInbox: true);
    }

    public function returnBack(Request $request, AccountOpeningRequest $accountOpeningRequest, AccountOpeningReferral $referral): RedirectResponse
    {
        $this->authorizeReferral($accountOpeningRequest, $referral);
        $data = $request->validate(['response' => ['nullable', 'string', 'max:2000']]);

        return $this->attempt(fn () => $this->review->returnBack($referral, $request->user(), $data['response'] ?? null),
            fn () => 'Returned with your comments.', toInbox: true);
    }

    public function recall(Request $request, AccountOpeningRequest $accountOpeningRequest, AccountOpeningReferral $referral): RedirectResponse
    {
        $this->authorizeReferral($accountOpeningRequest, $referral);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:2000']]);

        return $this->attempt(fn () => $this->review->recall($referral, $request->user(), $data['reason'] ?? null), fn () => 'Recalled. The request is no longer on hold.');
    }

    /** Comments the user may see on this request (submitted and resolved ones, plus their own drafts). */
    public function comments(Request $request, AccountOpeningRequest $accountOpeningRequest): JsonResponse
    {
        $this->authorizeVisibility($accountOpeningRequest);
        $user = $request->user();

        return response()->json([
            'can_comment' => $this->review->canComment($accountOpeningRequest, $user),
            'comments' => $accountOpeningRequest->comments()->visibleTo($user)->with(['user:id,name', 'resolver:id,name', 'referral.toDivision:id,short_name,name'])->get()
                ->map(fn (AccountOpeningComment $c) => $this->commentJson($c))->values(),
        ]);
    }

    public function saveComment(Request $request, AccountOpeningRequest $accountOpeningRequest): JsonResponse
    {
        $this->authorizeVisibility($accountOpeningRequest);
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'field_key' => ['required', 'string', 'max:150', 'regex:/^[A-Za-z0-9_.\-\[\]:]+$/'],
            'field_label' => ['nullable', 'string', 'max:190'],
            'section' => ['nullable', 'string', 'max:150'],
            'kind' => ['required', Rule::in(AccountOpeningComment::KINDS)],
            'body' => ['required', 'string', 'min:2', 'max:2000'],
        ]);

        try {
            $comment = $this->review->saveComment($accountOpeningRequest, $request->user(), $data);
        } catch (AccountOpeningWorkflowException $exception) {
            return response()->json(['message' => $exception->getMessage()], 403);
        }

        return response()->json(['comment' => $this->commentJson($comment->load('user:id,name'))]);
    }

    public function deleteComment(Request $request, AccountOpeningRequest $accountOpeningRequest, AccountOpeningComment $comment): JsonResponse
    {
        $this->authorizeComment($accountOpeningRequest, $comment);

        try {
            $this->review->deleteComment($comment, $request->user());
        } catch (AccountOpeningWorkflowException $exception) {
            return response()->json(['message' => $exception->getMessage()], 403);
        }

        return response()->json(['deleted' => true]);
    }

    public function submitComments(Request $request, AccountOpeningRequest $accountOpeningRequest): RedirectResponse|JsonResponse
    {
        $this->authorizeVisibility($accountOpeningRequest);

        try {
            $count = $this->review->submitComments($accountOpeningRequest, $request->user());
        } catch (AccountOpeningWorkflowException $exception) {
            return $request->expectsJson() ? response()->json(['message' => $exception->getMessage()], 422) : back()->with('error', $exception->getMessage());
        }

        $message = "{$count} comment(s) submitted.";

        return $request->expectsJson() ? response()->json(['submitted' => $count, 'message' => $message]) : back()->with('success', $message);
    }

    public function resolveComment(Request $request, AccountOpeningRequest $accountOpeningRequest, AccountOpeningComment $comment): RedirectResponse
    {
        $this->authorizeComment($accountOpeningRequest, $comment);
        $data = $request->validate(['resolution' => ['required', 'string', 'max:2000']]);

        return $this->attempt(fn () => $this->review->resolveComment($comment, $request->user(), $data['resolution']), fn () => 'Comment resolved.');
    }

    /**
     * @return array<string, mixed>
     */
    private function referralData(Request $request): array
    {
        return $request->validate([
            'to_user_id' => ['nullable', 'integer', 'exists:users,id', 'required_without:to_division_id'],
            'to_division_id' => ['nullable', 'integer', 'exists:divisions,id', 'required_without:to_user_id'],
            'purpose' => ['required', 'string', 'min:5', 'max:2000'],
            'priority' => ['nullable', Rule::in(AccountOpeningReferral::PRIORITIES)],
            'due_at' => ['nullable', 'date', 'after_or_equal:'.BankTime::today()],
        ], [
            'to_user_id.required_without' => 'Choose a division or a person.',
            'to_division_id.required_without' => 'Choose a division or a person.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function commentJson(AccountOpeningComment $comment): array
    {
        return [
            'id' => $comment->id,
            'field_key' => $comment->field_key,
            'field_label' => $comment->field_label,
            'section' => $comment->section,
            'kind' => $comment->kind,
            'body' => $comment->body,
            'status' => $comment->status,
            'author' => $comment->user?->name,
            'mine' => (int) $comment->user_id === (int) auth()->id(),
            'division' => $comment->referral?->toDivision?->short_name ?: $comment->referral?->toDivision?->name,
            'created_at' => $comment->created_at?->bank()->format('d M Y H:i'),
            'submitted_at' => $comment->submitted_at?->bank()->format('d M Y H:i'),
            'resolution' => $comment->resolution,
            'resolved_by' => $comment->resolver?->name,
            'resolved_at' => $comment->resolved_at?->bank()->format('d M Y H:i'),
        ];
    }

    private function attempt(Closure $action, Closure $message, bool $toInbox = false): RedirectResponse
    {
        try {
            $result = $action();
        } catch (AccountOpeningWorkflowException $exception) {
            return back()->with('error', $exception->getMessage())->withInput();
        }

        $redirect = $toInbox ? to_route('account-openings.reviews.inbox') : back();

        return $redirect->with('success', $message($result));
    }

    private function authorizeVisibility(AccountOpeningRequest $accountOpeningRequest): void
    {
        abort_unless(AccountOpeningRequest::visibleTo(auth()->user())->whereKey($accountOpeningRequest->id)->exists(), 404);
    }

    private function authorizeReferral(AccountOpeningRequest $accountOpeningRequest, AccountOpeningReferral $referral): void
    {
        $this->authorizeVisibility($accountOpeningRequest);
        abort_unless($referral->account_opening_request_id === $accountOpeningRequest->id, 404);
    }

    private function authorizeComment(AccountOpeningRequest $accountOpeningRequest, AccountOpeningComment $comment): void
    {
        $this->authorizeVisibility($accountOpeningRequest);
        abort_unless($comment->account_opening_request_id === $accountOpeningRequest->id, 404);
    }
}
