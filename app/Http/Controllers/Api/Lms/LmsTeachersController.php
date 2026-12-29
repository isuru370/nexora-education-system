<?php

namespace App\Http\Controllers\Api\Lms;

use App\Http\Controllers\Controller;
use App\Models\Teacher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/lms/teachers (header X-Lms-Key) - for this institute's NexoraLMS
 * site, to bring teachers online. Read only.
 *
 * Only when the "lms" feature is on and NEXORA_LMS_KEY is set and matches;
 * otherwise it does not exist (404). Sends what the LMS needs for a
 * teacher's account and page - never NIC, birthday, address or bank details.
 */
class LmsTeachersController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $key = (string) config('services.nexora.lms_key');
        $given = (string) $request->header('X-Lms-Key', '');

        if ($key === '' || $given === '' || ! hash_equals($key, $given)) {
            abort(404);
        }

        $teachers = Teacher::query()
            ->with(['classes' => fn ($q) => $q->where('is_active', true)->with('subject:id,subject_name')])
            ->orderBy('full_name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $teachers->map(fn (Teacher $t) => [
                'id' => $t->id,
                'custom_id' => $t->custom_id,
                'name' => $t->full_name,
                'initials' => $t->initials,
                'mobile' => $t->mobile,
                'email' => $t->email,
                'qualifications' => $t->graduation_details,
                'experience' => $t->experience,
                'subjects' => $t->classes->map(fn ($c) => $c->subject?->subject_name)->filter()->unique()->values()->all(),
                'is_active' => (bool) $t->is_active,
            ])->values(),
        ]);
    }
}
