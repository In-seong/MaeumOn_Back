<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Agent;
use App\Models\Customer;
use App\Services\DistributionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * 로그인
     */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required',
            'role' => 'nullable|string|in:AGENT,ADMIN',
        ]);

        $account = Account::where('username', $request->username)->first();

        if (!$account || !Hash::check($request->password, $account->password_hash)) {
            throw ValidationException::withMessages([
                'username' => ['아이디 또는 비밀번호가 올바르지 않습니다.'],
            ]);
        }

        // 고객은 ID/PW 로그인 불가 (OTP + PIN 방식 사용)
        if ($account->isCustomer()) {
            throw ValidationException::withMessages([
                'username' => ['고객 계정은 휴대폰 인증으로 로그인해주세요.'],
            ]);
        }

        // role 파라미터가 있으면 해당 role과 일치하는지 검증
        if ($request->role && $account->role !== $request->role) {
            throw ValidationException::withMessages([
                'username' => ['해당 계정은 이 서비스에 접근할 수 없습니다.'],
            ]);
        }

        if (!$account->is_active) {
            throw ValidationException::withMessages([
                'username' => ['비활성화된 계정입니다.'],
            ]);
        }

        // 새 토큰 발급 (기존 토큰 유지 → 모바일/PC 동시 로그인 허용)
        $token = $account->createToken('auth-token')->plainTextToken;

        // last_login_at 업데이트
        $account->update(['last_login_at' => now()]);

        // role에 맞는 관계 로드
        if ($account->role === 'AGENT') {
            $account->load('agent');
        } elseif ($account->role === 'ADMIN') {
            $account->load('admin.branch');
            if ($account->admin && $account->admin->isPartner()) {
                $account->admin->load('partner');
            }
        } else {
            $account->load('customer');
        }

        return response()->json([
            'success' => true,
            'data' => [
                'account' => $account,
                'token' => $token,
            ],
            'message' => '로그인 성공',
        ]);
    }

    /**
     * 로그아웃
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => '로그아웃 성공',
        ]);
    }

    /**
     * 비밀번호 변경
     */
    public function changePassword(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6|confirmed',
        ]);

        $account = $request->user();

        if (!Hash::check($request->current_password, $account->password_hash)) {
            throw ValidationException::withMessages([
                'current_password' => ['현재 비밀번호가 올바르지 않습니다.'],
            ]);
        }

        $account->update([
            'password_hash' => Hash::make($request->new_password),
        ]);

        return response()->json([
            'success' => true,
            'message' => '비밀번호가 변경되었습니다.',
        ]);
    }

    /**
     * 현재 사용자 정보
     */
    public function me(Request $request): JsonResponse
    {
        $account = $request->user();
        if ($account->role === 'AGENT') {
            $account->load('agent');
        } elseif ($account->role === 'ADMIN') {
            $account->load('admin.branch');
            if ($account->admin && $account->admin->isPartner()) {
                $account->admin->load('partner');
            }
        } else {
            $account->load('customer');
        }

        return response()->json([
            'success' => true,
            'data' => $account,
        ]);
    }

    /**
     * 계정 삭제
     */
    public function deleteAccount(Request $request): JsonResponse
    {
        $account = $request->user();

        DB::transaction(function () use ($account) {
            if ($account->role === Account::ROLE_AGENT && $account->agent) {
                $account->agent->update(['is_active' => false]);
            } elseif ($account->role === Account::ROLE_CUSTOMER && $account->customer) {
                $account->customer->update(['is_active' => false]);
            }

            $account->tokens()->delete();
            $account->update(['is_active' => false]);
        });

        return response()->json([
            'success' => true,
            'message' => '계정이 삭제되었습니다.',
        ]);
    }

    /**
     * 설계사 회원가입
     */
    public function agentRegister(Request $request): JsonResponse
    {
        $request->validate([
            'username' => 'required|string|max:50|unique:account,username',
            'password' => 'required|min:6|confirmed',
            'name' => 'required|string|max:50',
            'phone' => 'nullable|string|max:20',
        ]);

        $phone = $request->phone ? preg_replace('/\D/', '', $request->phone) : null;

        try {
            $agent = DB::transaction(function () use ($request, $phone) {
                $account = Account::create([
                    'username' => $request->username,
                    'password_hash' => Hash::make($request->password),
                    'role' => Account::ROLE_AGENT,
                    'is_active' => false,
                ]);

                $maxNum = (int) DB::table('agent')
                    ->where('agent_id', 'like', 'A%')
                    ->lockForUpdate()
                    ->selectRaw('MAX(CAST(SUBSTRING(agent_id, 2) AS UNSIGNED)) as max_num')
                    ->value('max_num');
                $agentId = 'A' . str_pad((string) ($maxNum + 1), 7, '0', STR_PAD_LEFT);

                return Agent::create([
                    'agent_id' => $agentId,
                    'account_id' => $account->account_id,
                    'name' => $request->name,
                    'phone' => $phone,
                    'is_active' => false,
                ]);
            });
        } catch (\Illuminate\Database\QueryException $e) {
            if ($e->getCode() === '23000') {
                return response()->json([
                    'success' => false,
                    'message' => '이미 사용 중인 아이디입니다.',
                ], 422);
            }
            \Log::error('설계사 회원가입 실패', [
                'error' => $e->getMessage(),
                'code' => $e->getCode(),
            ]);
            return response()->json([
                'success' => false,
                'message' => '회원가입 처리 중 오류가 발생했습니다. 잠시 후 다시 시도해주세요.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => '회원가입이 완료되었습니다. 관리자 승인 후 로그인할 수 있습니다.',
        ], 201);
    }

    /**
     * 회원가입 (테스트용)
     */
    public function register(Request $request): JsonResponse
    {
        $request->validate([
            'username' => 'required|string|max:50|unique:account,username',
            'password' => 'required|min:6|confirmed',
            'name' => 'required|string|max:100',
            'phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:100',
        ]);

        $account = Account::create([
            'username' => $request->username,
            'password_hash' => Hash::make($request->password),
            'role' => Account::ROLE_CUSTOMER,
            'is_active' => true,
        ]);

        // Customer ID 생성 (C + 7자리 순번) — 소프트삭제 포함
        $lastCustomer = Customer::withTrashed()
            ->where('customer_id', 'like', 'C%')
            ->orderByRaw('CAST(SUBSTRING(customer_id, 2) AS UNSIGNED) DESC')
            ->first();
        $nextNum = $lastCustomer
            ? (int) substr($lastCustomer->customer_id, 1) + 1
            : 1;
        $customerId = 'C' . str_pad((string) $nextNum, 7, '0', STR_PAD_LEFT);

        Customer::create([
            'customer_id' => $customerId,
            'account_id' => $account->account_id,
            'name' => $request->name,
            'phone' => $request->phone,
            'email' => $request->email,
            'is_active' => true,
        ]);

        app(DistributionService::class)->enqueueCustomerAuto($customerId);

        $token = $account->createToken('auth-token')->plainTextToken;

        $account->load('customer');

        return response()->json([
            'success' => true,
            'data' => [
                'account' => $account,
                'token' => $token,
            ],
            'message' => '회원가입 성공',
        ], 201);
    }
}
