<?php

namespace App\Http\Controllers;

use App\Enums\Common;
use App\Enums\LoginMethod;
use App\Models\User;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use UnexpectedValueException;

class PortalLoginController extends Controller
{
    public function index()
    {
        // 登入失敗會導回這裡，此時上一頁是 callback 或 Portal，要保留原本記住的頁面
        $previousUrl = url()->previous();
        if ($this->canReturnTo($previousUrl)) {
            session(['previous_page' => $previousUrl]);
        }

        return view('basic.portal');
    }

    public function redirectToProvider()
    {
        return Socialite::with('portal')->redirect();
    }

    public function handleProviderCallback(Request $request): \Illuminate\Http\RedirectResponse
    {
        // 在 Portal 按拒絕時只會帶 error，沒有可以換取資料的 code
        if (!$request->filled('code')) {
            return redirect()->route('portal.index')->with('status', '尚未完成 Portal 授權，請重新登入。');
        }

        try {
            $user_portal = Socialite::with('portal')->user();
        } catch (InvalidStateException $e) {
            // state 不符代表這次登入不是由此瀏覽器發起，或 session 已過期
            return redirect()->route('portal.index')->with('status', '登入逾時或驗證失敗，請重新登入。');
        } catch (GuzzleException|UnexpectedValueException $e) {
            // 連不上、回傳錯誤，或回 200 但內容不是預期的格式
            report($e);
            return redirect()->route('portal.index')->with('status', 'Portal 暫時無法使用，請稍後再試。');
        }

        $portalIdentifier = (string) $user_portal->getId();
        $studentId = $user_portal->user['studentId'] ?? null;
        $email = $user_portal->user['email'] ?? null;
        $existUser = $this->findUser($portalIdentifier, $studentId, $email);
        $academyRecords = $user_portal->user['academyRecords'] ?? null;
        if (is_null($existUser)) {
            if (blank($email)) {
                return redirect()->route('portal.index')->with('status', 'Portal 沒有提供電子信箱，無法建立帳號，請聯絡網管。');
            }

            $user = new User();
            $user->student_id = $studentId;
            $user->portal_identifier = $portalIdentifier;
            $user->name_zh = $user_portal->user['chineseName'] ?? $email;
            $user->name_en = $user_portal->user['englishName'] ?? null;
            $user->email = $email;
            $user->phone = $user_portal->user['mobilePhone'] ?? null;
            $user->personal_id = $user_portal->user['personalId'] ?? null;
            $user->gender = $user_portal->user['gender'] ?? null;
            $user->birthday = $user_portal->user['birthday'] ?? null;
            $user->department_level = $this->getDepartmentLevel($academyRecords);
            $user->login_method = LoginMethod::PORTAL;
            $user->create_user = Common::SYSTEM_USER;
            $user->modify_user = Common::SYSTEM_USER;
            $user->save();
            Auth::login($user);
        } else {
            // 之前登入的人若沒有以下資料，要重新寫入
            $existUser->phone = $existUser->phone ?? ($user_portal->user['mobilePhone'] ?? null);
            $existUser->personal_id ??= $user_portal->user['personalId'] ?? null;
            $existUser->gender = $existUser->gender ?? ($user_portal->user['gender'] ?? null);
            $existUser->birthday = $existUser->birthday ?? ($user_portal->user['birthday'] ?? null);
            $existUser->department_level = $existUser->department_level ?? $this->getDepartmentLevel($academyRecords);
            $existUser->login_method = $existUser->login_method ?? LoginMethod::PORTAL;
            if (is_null($existUser->portal_identifier)
                && User::where('portal_identifier', $portalIdentifier)->doesntExist()) {
                $existUser->portal_identifier = $portalIdentifier;
            }
            $existUser->save();
            Auth::login($existUser);
        }
        $this->logUserLoginInfo();

        return redirect()->intended(session()->pull('previous_page', route('index')));
    }

    /**
     * 只回到本站、且不屬於登入流程的頁面
     */
    private function canReturnTo(string $url): bool
    {
        $path = Str::after($url, url('/'));

        return ($url === url('/') || Str::startsWith($url, url('/') . '/')) && !Str::startsWith($path, '/portal');
    }

    public function logout(): \Illuminate\Http\RedirectResponse
    {
        // session 失效後就取不到上一頁，要先記下來
        $previousUrl = url()->previous();

        // 將目前使用者登出
        Auth::logout();
        session()->invalidate();
        session()->regenerateToken();

        return redirect()->to($previousUrl);
    }

    /**
     * 找出這個 Portal 帳號對應的使用者
     *
     * email 可由使用者自行修改，不能用來辨識身分。只有還沒記錄 Portal 識別碼、也沒有學號的舊帳號，
     * 才在第一次登入時用 email 對應一次；對應到多筆時無法判斷是誰，視為新使用者。
     */
    private function findUser(string $portalIdentifier, ?string $studentId, ?string $email): ?User
    {
        $user = is_null($studentId) ? null : User::where('student_id', $studentId)->first();
        $user ??= User::where('portal_identifier', $portalIdentifier)->first();

        if ($user || !is_null($studentId)) {
            return $user;
        }

        if (blank($email)) {
            return null;
        }

        $legacyUsers = User::where('email', $email)
            ->whereNull('portal_identifier')
            ->whereNull('student_id')
            ->limit(2)
            ->get();

        return $legacyUsers->count() === 1 ? $legacyUsers->first() : null;
    }

    private function getDepartmentLevel($academyRecords)
    {
        // 檢查 $academyRecords 是否為 null
        if (is_null($academyRecords)) {
            return null;
        }

        // 建立年級的對應關係
        $grades = [
            '1' => '一年級',
            '2' => '二年級',
            '3' => '三年級',
            '4' => '四年級'
        ];

        // 取得年級的第一個數字
        $gradeNumber = substr($academyRecords['grad'], 0, 1);
        $grade = $grades[$gradeNumber] ?? '';

        // 組合最終的結果
        if ($academyRecords['name'] && $grade) {
            return "{$academyRecords['name']}$grade";
        }

        return $academyRecords['name']; // 如果資料不完整，返回系名
    }

    private function logUserLoginInfo(): void
    {
        Log::info('User login', ['user_id' => Auth::id()]);
    }
}
