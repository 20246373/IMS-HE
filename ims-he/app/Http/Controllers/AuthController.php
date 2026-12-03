<?php

namespace App\Http\Controllers;

use App\Mail\ResetPasswordEmail;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Throwable;

// Customer and employee sign-in share one form and keep guard-specific authentication handlers.
// Employees sign up with email + password too, but get the role "Pending" until the Administrator assigns a real one.
class AuthController extends Controller
{
    private const INVALID_CREDENTIALS = 'Invalid email or password.';

    private const NEW_ACCOUNT = 'This account is new and still uses its default password. Log in with the default password your administrator gave you, then you must change your password.';

    private const LOCKED = 'Account locked after 3 failed attempts. Contact the administrator.';

    /** The shared sign-in page accepts email and password for either account guard. */
    public function showLogin(Request $request)
    {
        if ($request->query('as') === 'employee') {
            return redirect()->route('staff.login');
        }

        if ($request->query('as') === 'customer') {
            return redirect()->route('customer.login');
        }

        return view('auth.login');
    }

    public function showEmployeeLogin()
    {
        return view('auth.login');
    }

    public function showCustomerLogin()
    {
        return view('auth.login');
    }

    public function loginByEmail(Request $request)
    {
        $data = $request->validate([
            'login' => 'required|string|max:100',
            'password' => 'required|string',
        ]);

        $email = mb_strtolower(trim($data['login']));
        $user = User::where('email', $email)->first();
        $customer = Customer::where('email', $email)->first();

        if ($user && $customer) {
            $userPasswordMatches = Hash::check($data['password'], $user->password);
            $customerPasswordMatches = Hash::check($data['password'], $customer->password);

            if ($userPasswordMatches === $customerPasswordMatches) {
                return $userPasswordMatches
                    ? back()->withErrors(['login' => self::INVALID_CREDENTIALS])->onlyInput('login')
                    : $this->loginEmployee($request);
            }

            return $userPasswordMatches
                ? $this->loginEmployee($request)
                : $this->loginCustomerOnly($request);
        }

        if ($user) {
            return $this->loginEmployee($request);
        }

        if ($customer) {
            return $this->loginCustomerOnly($request);
        }

        return back()->withErrors(['login' => self::INVALID_CREDENTIALS])->onlyInput('login');
    }

    /** Keeps the legacy sign-up URL and sends visitors straight to customer registration. */
    public function chooseRegister()
    {
        return redirect()->route('customer.register');
    }

    public function showForgotPassword()
    {
        return view('auth.forgot-password');
    }

    public function sendPasswordResetLink(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:100']]);
        $email = mb_strtolower(trim($data['email']));
        $customer = Customer::where('email', $email)->first();
        $user = $customer ? null : User::where('email', $email)->first();

        if ($customer || $user) {
            $guard = $customer ? 'customer' : 'web';
            $id = $customer ? $customer->customer_id : $user->user_id;
            $passwordHash = $customer ? $customer->password : $user->password;
            $url = URL::temporarySignedRoute('password.reset', now()->addMinutes(60), [
                'guard' => $guard,
                'id' => $id,
                'hash' => hash('sha256', $passwordHash),
            ]);

            try {
                Mail::to($email)->send(new ResetPasswordEmail($url));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return back()->with('status', 'If that email exists, we sent a link.');
    }

    public function showResetPassword(Request $request, string $guard, int $id, string $hash)
    {
        $account = $this->validResetAccount($request, $guard, $id, $hash);
        if (! $account) {
            return redirect()->route('password.forgot')
                ->withErrors(['email' => 'This password reset link is invalid or has expired.']);
        }

        return view('auth.reset-password', compact('guard', 'id', 'hash'));
    }

    public function resetPassword(Request $request, string $guard, int $id, string $hash)
    {
        $account = $this->validResetAccount($request, $guard, $id, $hash);
        if (! $account) {
            return redirect()->route('password.forgot')
                ->withErrors(['email' => 'This password reset link is invalid or has expired.']);
        }

        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ]);
        $account->update(['password' => $data['password']]);

        if ($guard === 'web') {
            AuditLog::record('Password Reset', 'users', $account->user_id, $account->user_id);
        } else {
            AuditLog::recordByCustomer('Password Reset', 'customers', $account->customer_id, $account->customer_id);
        }

        return redirect()->route($guard === 'web' ? 'staff.login' : 'customer.login')
            ->with('status', 'Your password has been reset. You can now log in.');
    }

    /** Authenticates staff accounts only; customer records are never considered on this endpoint. */
    public function loginEmployee(Request $request)
    {
        $data = $request->validate([
            'login' => 'required|string|max:100',
            'password' => 'required|string',
        ]);

        $email = mb_strtolower(trim($data['login']));
        $user = User::where('email', $email)->first();

        if (! $user) {
            return back()->withErrors(['login' => self::INVALID_CREDENTIALS])->onlyInput('login');
        }

        return $this->loginStaff($request, $user, $data['password'], self::INVALID_CREDENTIALS);
    }

    /** Authenticates customer accounts only; staff credentials cannot be used from the customer form. */
    public function loginCustomerOnly(Request $request)
    {
        $data = $request->validate([
            'login' => 'required|string|max:100',
            'password' => 'required|string',
        ]);

        $email = mb_strtolower(trim($data['login']));
        $customer = Customer::where('email', $email)->first();

        if (! $customer) {
            return back()->withErrors(['login' => self::INVALID_CREDENTIALS])->onlyInput('login');
        }

        return $this->loginCustomer($request, $customer, $data['password'], self::INVALID_CREDENTIALS);
    }

    private function loginStaff(Request $request, User $user, string $password, string $invalidMessage)
    {
        if ($user->isLocked()) {
            return back()->withErrors(['login' => self::LOCKED])->onlyInput('login');
        }

        if (! Hash::check($password, $user->password)) {
            $user->increment('login_attempt_count');

            if ($user->login_attempt_count >= User::MAX_LOGIN_ATTEMPTS) {
                $user->update(['status' => User::STATUS_LOCKED]);
                AuditLog::record('Locked', 'users', $user->user_id, $user->user_id);

                return back()->withErrors(['login' => self::LOCKED])->onlyInput('login');
            }

            // A new account still on its default password gets a hint instead of the usual error.
            // (The lockout above still applies; the default-password rule itself is not shown here.)
            return back()->withErrors(['login' => $user->must_change_password ? self::NEW_ACCOUNT : $invalidMessage])->onlyInput('login');
        }

        $user->update(['login_attempt_count' => 0, 'last_login' => now()]);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        AuditLog::record('Login', 'users', $user->user_id);

        if ($user->must_change_password) {
            return redirect()->route('password.change');
        }

        return $user->isPending()
            ? redirect()->route('staff.pending')
            : redirect()->intended(route('dashboard'));
    }

    private function loginCustomer(Request $request, Customer $customer, string $password, string $invalidMessage)
    {
        if (! Hash::check($password, $customer->password)) {
            return back()->withErrors(['login' => $invalidMessage])->onlyInput('login');
        }

        if (! $customer->hasVerifiedEmail()) {
            return back()
                ->withErrors(['login' => 'Please verify your email address first. Check your inbox for the link, or resend it below.'])
                ->with('unverified_email', $customer->email)
                ->onlyInput('login');
        }

        Auth::guard('customer')->login($customer);
        $request->session()->regenerate();
        AuditLog::recordByCustomer('Login', 'customers', $customer->customer_id, $customer->customer_id);

        return redirect()->intended(route('home'));
    }

    public function showRegister()
    {
        return view('auth.register-employee');
    }

    public function register(Request $request)
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:50'],
            'last_name' => ['required', 'string', 'max:50'],
            'email' => ['required', 'email', 'max:100', Rule::unique('users', 'email'), Rule::unique('customers', 'email')],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],   // bcrypt reads only 72 bytes
        ], ['email.unique' => 'This email is already registered.', 'password.confirmed' => 'The two passwords do not match.']);

        $user = User::create([
            'first_name' => trim($data['first_name']),
            'last_name' => trim($data['last_name']),
            'email' => $data['email'],
            'password' => $data['password'],             // hashed by the model cast
            'role' => User::PENDING,
            'status' => User::STATUS_ACTIVE,
        ]);

        AuditLog::record('Registered', 'users', $user->user_id, $user->user_id);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->route('staff.pending');
    }

    /** First login of an account the Administrator created: the default password must be replaced. */
    public function showChangePassword(Request $request)
    {
        if (! $request->user()->must_change_password) {
            return redirect()->route('dashboard');
        }

        return view('auth.change-password');
    }

    public function changePassword(Request $request)
    {
        $user = $request->user();

        if (! $user->must_change_password) {
            return redirect()->route('dashboard');
        }

        $data = $request->validate(
            ['password' => ['required', 'string', 'min:8', 'max:72', 'confirmed']],
            ['password.confirmed' => 'The two passwords do not match.'],
        );

        if (Hash::check($data['password'], $user->password)) {
            return back()->withErrors(['password' => 'Choose a new password, not the default one.']);
        }

        $user->update(['password' => $data['password'], 'must_change_password' => false]);
        AuditLog::record('Password Changed', 'users', $user->user_id);

        return redirect()->route($user->isPending() ? 'staff.pending' : 'dashboard')
            ->with('status', 'Your password has been changed.');
    }

    public function showAccountPassword(Request $request)
    {
        if ($request->user()->must_change_password) {
            return redirect()->route('password.change');
        }

        return view('auth.account-password');
    }

    public function updateAccountPassword(Request $request)
    {
        $user = $request->user();

        if ($user->must_change_password) {
            return redirect()->route('password.change');
        }

        $data = $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed', 'different:current_password'],
        ]);

        $user->update(['password' => $data['password']]);
        AuditLog::record('Password Changed', 'users', $user->user_id);

        return redirect()->route('dashboard')->with('status', 'Your password has been changed.');
    }

    public function pending(Request $request)
    {
        if (! $request->user()->isPending()) {
            return redirect()->route('dashboard');
        }

        return view('auth.pending');
    }

    public function logout(Request $request)
    {
        AuditLog::record('Logout', 'users', Auth::id());

        Auth::logout();
        $request->session()->invalidate();        // destroys session data (SRS 4.3.b)
        $request->session()->regenerateToken();

        return redirect()->route('staff.login');
    }

    private function validResetAccount(Request $request, string $guard, int $id, string $hash)
    {
        if (! $request->hasValidSignature() || ! in_array($guard, ['customer', 'web'], true)) {
            return null;
        }

        $account = $guard === 'customer'
            ? Customer::find($id)
            : User::find($id);

        if (! $account || ! hash_equals(hash('sha256', $account->password), $hash)) {
            return null;
        }

        return $account;
    }
}
