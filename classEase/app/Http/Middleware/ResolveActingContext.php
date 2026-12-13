<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves an optional, server-verified teacher acting context.
 *
 * The header only selects a context. Authorization is always derived
 * from the authenticated user: role admin, a tenant-bound account and
 * an active same-tenant Teacher profile. Downstream code must read the
 * validated request attributes, never the raw header.
 *
 * Must run after auth:sanctum and resolve-tenant.
 */
class ResolveActingContext
{
    public const HEADER = 'X-ClassEase-Acting-As';

    public const ACTING_AS_ATTRIBUTE = 'acting_as';

    public const TEACHER_ID_ATTRIBUTE = 'acting_teacher_id';

    public function handle(Request $request, Closure $next): Response
    {
        $value = $request->header(self::HEADER);

        if ($value === null || trim((string) $value) === '') {
            return $next($request);
        }

        if (trim((string) $value) !== 'teacher') {
            return response()->json([
                'message' => 'Unsupported acting context.',
            ], 400);
        }

        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if ($user->role !== 'admin') {
            return response()->json([
                'message' => 'Teacher acting context is only available to tenant admins.',
            ], 403);
        }

        if ($user->tenant_id === null) {
            return response()->json([
                'message' => 'Teacher acting context requires a tenant admin account.',
            ], 403);
        }

        $teacher = $user->teacher()
            ->where('tenant_id', $user->tenant_id)
            ->first();

        if ($teacher === null) {
            return response()->json([
                'message' => 'No active teacher profile is linked to this account.',
            ], 403);
        }

        $request->attributes->set(self::ACTING_AS_ATTRIBUTE, 'teacher');
        $request->attributes->set(self::TEACHER_ID_ATTRIBUTE, $teacher->id);

        return $next($request);
    }
}
