<?php

namespace App\Http\Controllers\Web\CashClosing;

use App\Http\Controllers\Controller;
use App\Models\CashSession;
use App\Services\Branch\BranchAccessService;
use App\Services\Web\CashClosing\CashClosingService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Cash closing (feature "cash_closing"). See CashClosingService.
 */
class CashClosingController extends Controller
{
    public function __construct(
        protected CashClosingService $service,
        protected BranchAccessService $branchAccess
    ) {}

    /** My drawer: open it, see the money, close it. */
    public function index(Request $request)
    {
        $user = $request->user();
        $session = $this->service->openSessionOf($user->id);

        return view('cash-closing.index', [
            'session' => $session,
            'summary' => $session ? $this->service->summary($session) : null,
            'branches' => $this->branchAccess->getAccessibleBranches(),
            'denominations' => CashClosingService::DENOMINATIONS,
            'recent' => CashSession::query()->with('branch:id,name', 'receivedBy:id,name')
                ->where('user_id', $user->id)
                ->where('status', '!=', CashSession::STATUS_OPEN)
                ->latest('id')->limit(10)->get(),
        ]);
    }

    public function open(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'opening_float' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'open_note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->service->open($request->user(), (int) $data['branch_id'], (float) $data['opening_float'], $data['open_note'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', \App\Support\ErrorDetail::safe($e));
        }

        return redirect()->route('cash-closing.index')->with('success', 'Cash drawer opened.');
    }

    public function close(Request $request, CashSession $session): RedirectResponse
    {
        $data = $request->validate([
            'counts' => ['nullable', 'array'],
            'counts.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'close_note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $session = $this->service->close($session, $request->user(), $data['counts'] ?? [], $data['close_note'] ?? null);
        } catch (DomainException $e) {
            return back()->withInput()->with('error', \App\Support\ErrorDetail::safe($e));
        }

        $difference = (float) $session->difference;
        $message = abs($difference) < 0.01
            ? 'Cash drawer closed. The count is correct.'
            : 'Cash drawer closed. Difference: LKR ' . number_format($difference, 2) . '.';

        return redirect()->route('cash-closing.show', $session)->with('success', $message . ' Hand the cash to the admin.');
    }

    /** Admin / branch admin: every drawer of their branches. */
    public function sessions(Request $request)
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'branch_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:open,closed,received'],
        ]);

        $from = Carbon::parse($data['from'] ?? now()->subDays(6)->toDateString())->startOfDay();
        $to = Carbon::parse($data['to'] ?? now()->toDateString())->endOfDay();
        $branchIds = $this->branchAccess->getBranchIds()->map(fn ($id) => (int) $id);

        $sessions = CashSession::query()
            ->with('branch:id,name', 'user:id,name', 'receivedBy:id,name')
            ->whereIn('branch_id', $branchIds)
            ->when($data['branch_id'] ?? null, fn ($query, $id) => $query->where('branch_id', $id))
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            // open drawers always show (an old one not closed is a problem to see)
            ->where(fn ($query) => $query->whereBetween('opened_at', [$from, $to])->orWhere('status', CashSession::STATUS_OPEN))
            ->orderByDesc('opened_at')
            ->get();

        $changed = $sessions->mapWithKeys(fn (CashSession $session) => [$session->id => $this->service->changedSinceClose($session)]);
        $live = $sessions->filter->isOpen()->mapWithKeys(fn (CashSession $session) => [$session->id => $this->service->summary($session)['expected']]);

        return view('cash-closing.sessions', [
            'sessions' => $sessions,
            'changed' => $changed,
            'live' => $live,
            'branches' => $this->branchAccess->getAccessibleBranches(),
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'branch_id' => $data['branch_id'] ?? null,
                'status' => $data['status'] ?? null,
            ],
            'totals' => [
                'expected' => round((float) $sessions->sum('expected_cash'), 2),
                'counted' => round((float) $sessions->sum('counted_cash'), 2),
                'difference' => round((float) $sessions->sum('difference'), 2),
            ],
        ]);
    }

    public function show(Request $request, CashSession $session)
    {
        $this->authorizeView($request, $session);

        $session->load('branch:id,name', 'user:id,name', 'receivedBy:id,name');

        return view('cash-closing.show', [
            'session' => $session,
            'summary' => $session->isOpen() ? $this->service->summary($session) : null,
            'changed' => $this->service->changedSinceClose($session),
            'denominations' => CashClosingService::DENOMINATIONS,
        ]);
    }

    public function receive(Request $request, CashSession $session): RedirectResponse
    {
        $data = $request->validate(['receive_note' => ['nullable', 'string', 'max:255']]);

        try {
            $this->service->receive($session, $request->user(), $data['receive_note'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', \App\Support\ErrorDetail::safe($e));
        }

        return back()->with('success', 'Cash received.');
    }

    public function reopen(Request $request, CashSession $session): RedirectResponse
    {
        try {
            $this->service->reopen($session, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', \App\Support\ErrorDetail::safe($e));
        }

        return back()->with('success', 'Cash drawer opened again. The cashier can count and close it again.');
    }

    /** The cashier sees their own drawers; admins / branch admins their branches'. */
    protected function authorizeView(Request $request, CashSession $session): void
    {
        $user = $request->user();
        $role = $user->userType ? strtoupper($user->userType->code) : '';

        if ((int) $session->user_id === (int) $user->id) {
            return;
        }

        abort_unless(
            in_array($role, ['SUPER_ADMIN', 'ADMIN', 'BRANCH_ADMIN'], true)
                && $this->branchAccess->canAccessBranch((int) $session->branch_id),
            403
        );
    }
}
