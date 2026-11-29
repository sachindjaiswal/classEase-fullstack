<?php

namespace App\Http\Controllers;

use App\Models\Scopes\TenantScope;
use App\Models\Teacher;
use App\Models\Tenant;
use App\Models\User;
use App\Tenant\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Register a student account into an institution (tenant).
     *
     * Registration is open, but a tenant_slug (school code) is required —
     * an account is always created inside exactly one institution, and
     * admins/teachers are created by that institution's admin.
     */
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->whereNull('deleted_at')],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
            'tenant_slug' => ['required', 'string', 'max:255', Rule::exists('tenants', 'slug')->whereNull('deleted_at')],
        ]);

        $tenant = Tenant::query()->where('slug', $validated['tenant_slug'])->firstOrFail();

        // Bind the target tenant so the model hook stamps the new
        // account with the right institution, then restore whatever was
        // bound before (nothing, in a normal request).
        $previousTenant = TenantContext::id();
        TenantContext::set((int) $tenant->id);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => 'student',
            'tenant_id' => $tenant->id,
        ]);

        TenantContext::set($previousTenant);

        $token = $user->createToken('classEase-api-token')->plainTextToken;

        return response()->json([
            'message' => 'Registration successful',
            'user' => $user,
            ...$this->teacherCapability($user),
            'token' => $token,
        ], 201);
    }

    /**
     * Login
     */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // Credential lookup must ignore tenant scoping: the tenant is
        // derived from the account itself, and no context is bound yet.
        $user = User::withoutGlobalScope(TenantScope::class)
            ->where('email', $request->email)
            ->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        $token = $user->createToken('classEase-api-token')->plainTextToken;

        return response()->json([
            'message' => 'Login successful',
            'user' => $user,
            ...$this->teacherCapability($user),
            'token' => $token,
        ]);
    }

    /**
     * Get currently authenticated user (with their institution)
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('tenant');

        return response()->json([
            'user' => $user,
            ...$this->teacherCapability($user),
        ]);
    }

    /**
     * Resolve the authenticated user's active Teacher capability.
     *
     * Login has no bound TenantContext, so the profile is queried with
     * an explicit tenant boundary rather than through the relationship.
     */
    private function teacherCapability(User $user): array
    {
        if (! in_array($user->role, ['admin', 'teacher'], true) || $user->tenant_id === null) {
            return [
                'teacher_capability' => false,
                'teacher' => null,
            ];
        }

        $teacher = Teacher::withoutGlobalScope(TenantScope::class)
            ->where('user_id', $user->id)
            ->where('tenant_id', $user->tenant_id)
            ->first();

        if ($teacher === null) {
            return [
                'teacher_capability' => false,
                'teacher' => null,
            ];
        }

        return [
            'teacher_capability' => true,
            'teacher' => [
                'id' => $teacher->id,
                'first_name' => $teacher->first_name,
                'middle_name' => $teacher->middle_name,
                'surname' => $teacher->surname,
                'contact' => $teacher->contact,
                'designation' => $teacher->designation,
            ],
        ];
    }

    /**
     * Logout
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logout successful',
        ]);
    }
}
