<?php

namespace App\Http\Controllers\Web\StudentIdSettings;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Support\StudentIdFormat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Nexora Admin > Student ID (Super Admin): the letters at the start of a
 * new student's ID. See App\Support\StudentIdFormat.
 */
class StudentIdSettingsController extends Controller
{
    public function index(): View
    {
        return view('student-id-format.index', [
            'prefix' => StudentIdFormat::prefix(),
            'default' => StudentIdFormat::DEFAULT,
            'example' => StudentIdFormat::example(),
            // the newest IDs given, so the change can be seen
            'latest' => Student::query()->latest('id')->limit(5)->pluck('custom_id')->filter()->values(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge(['prefix' => strtoupper(trim((string) $request->input('prefix')))]);

        $validated = $request->validate([
            'prefix' => ['required', 'string', 'regex:' . StudentIdFormat::PATTERN],
        ], [
            'prefix.regex' => 'Use 1 to 4 English capital letters (A-Z), no numbers or spaces.',
        ]);

        StudentIdFormat::save($validated['prefix']);

        return redirect()
            ->route('student-id-format.index')
            ->with('success', 'Saved. New students get IDs like ' . StudentIdFormat::example() . '.');
    }
}
