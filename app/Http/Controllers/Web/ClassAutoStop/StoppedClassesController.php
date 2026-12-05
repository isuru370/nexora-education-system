<?php

namespace App\Http\Controllers\Web\ClassAutoStop;

use App\Http\Controllers\Controller;
use App\Models\ClassAutoStop;
use App\Services\Web\ClassSchedule\ClassAutoStopService;
use App\Support\ClassAutoStopRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Academic > Stopped Classes (Admin, Branch Admin: own branches): classes
 * stopped after N cancelled class days in a row; make one active again.
 * The N setting: Admin only.
 */
class StoppedClassesController extends Controller
{
    public function __construct(private ClassAutoStopService $service) {}

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), [ClassAutoStop::STOPPED, ClassAutoStop::REACTIVATED], true)
            ? $request->query('status')
            : null;

        return view('stopped-classes.index', [
            'stops' => $this->service->list($status),
            'status' => $status,
            'days' => ClassAutoStopRule::days(),
            'canSet' => $this->isAdmin(),
        ]);
    }

    public function reactivate(ClassAutoStop $stop): RedirectResponse
    {
        try {
            $this->service->reactivate($stop, auth()->id());
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', ($stop->studentClass->class_name ?? 'The class') . ' is active again, with its class days from today.');
    }

    public function settings(Request $request): RedirectResponse
    {
        abort_unless($this->isAdmin(), 403);

        $data = $request->validate([
            'days' => ['required', 'integer', 'min:0', 'max:' . ClassAutoStopRule::MAX],
        ]);
        ClassAutoStopRule::save((int) $data['days']);

        return back()->with('success', (int) $data['days'] === 0
            ? 'Stopping classes is off.'
            : 'Saved: a class stops after ' . (int) $data['days'] . ' cancelled class days in a row.');
    }

    private function isAdmin(): bool
    {
        return in_array(strtoupper((string) auth()->user()?->userType?->code), ['SUPER_ADMIN', 'ADMIN'], true);
    }
}
