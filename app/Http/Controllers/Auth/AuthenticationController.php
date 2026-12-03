<?php

namespace App\Http\Controllers\Auth;

use App\Rules\Recaptcha;

use App\Http\Controllers\Controller;
use App\Models\MailTemplate;
use App\Services\MailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use App\Models\DesignTemplate;
use App\Models\Basket;
use  Illuminate\Support\Facades\Session;
use Laravel\Socialite\Facades\Socialite;
use App\Models\OtpVerification;
use App\Mail\ForgetPasswordMail;
use Illuminate\Support\Facades\Mail;
use Carbon\Carbon;
use Illuminate\Support\Str;
use App\Models\Country;
use App;
use App\Models\Language;
use App\Models\MetaVendor;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;


class AuthenticationController extends Controller
{
    public function index(){

        return view('Authentication.login');

    }
    // public function loginProcc(Request $request)
    // {
    //     $request->validate([
    //         'email' => 'required|email',
    //         'password' => 'required|min:6',
    //     ]);

    //     if (Auth::attempt(['email' => $request->email, 'password' => $request->password])) {
    //         $user = Auth::user();
    //         $locale = app()->getLocale();

    //         if ($user->user_type === 'admin') {
    //             return redirect()->route('admin_dashboard')->with('success', 'Welcome Admin!');
    //         } elseif ($user->user_type === 'user') {
    //             return redirect()->route('user-dashboard',['locale' => $locale])->with('success', 'Successfully logged in!');
    //         } elseif ($user->user_type === 'vendor') {
    //             return redirect()->route('vendor-overview', ['locale' => $locale])
    //                 ->with('success', 'Welcome, Vendor!');
    //         } else {
    //             Auth::logout();
    //             return redirect()->route('login')->with('loginerror', 'Access Denied!');
    //         }
    //     } else {
    //         return redirect()->route('login')->with('loginerror', 'Invalid email or password.');
    //     }
    // }

    public function loginProcc(Request $request)
    {
        $throttleKey = Str::lower($request->input('email')) . '|' . $request->ip();

        // Brute-force protection: Lock account after 5 failed attempts for 10 minutes (600s)
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $minutes = max(1, (int) ceil($seconds / 60));
            return redirect()->back()->with('error', "Too many login attempts. For your security, this account is temporarily locked. Please try again in {$minutes} minute" . ($minutes > 1 ? 's' : '') . '.');
        }

        $request->validate([
            'email' => 'required|email',
            'password' => 'required|min:6',
            'g-recaptcha-response' => ['required', new Recaptcha('login')],
        ], [
            'g-recaptcha-response.required' => 'Security check token is missing. Please refresh and try again.',
        ]);

        $credentials = $request->only('email', 'password');

        $user = User::where('email', $request->email)->first();
        if (!$user) {
            RateLimiter::hit($throttleKey, 600);
            $isFromModal = $request->has('is_modal') || session('register_from_modal');
            session([
                'register_email' => $request->email,
                'register_password' => $request->password,
                'register_is_google' => false,
                'register_from_modal' => $isFromModal,
            ]);

            if ($isFromModal) {
                session(['register_profile_needed' => true]);
                if (session()->has('pending_review_business_id')) {
                    session(['pending_review_business_id' => session('pending_review_business_id')]);
                }
                return redirect()->back();
            }

            $lang = app()->getLocale() ?? session('lang_code', 'en-us');
            return redirect()->to("/{$lang}/sign-in/details");
        }

        if (Auth::attempt($credentials)) {
            RateLimiter::clear($throttleKey);
            $user = Auth::user();

            if ($user->status === 'pending') {
                Auth::logout();
                return redirect()->back()->with('error', static_text('error_auth_account_deactivated') ?: 'Your account has been deactivated.');
            }

            // Create a token once at login and save it to session
            $token = $user->createToken('user_token')->plainTextToken;
            session([
                'api_token' => $token,
                'user_id' => $user->id,
            ]);

            // Two-Factor Authentication (2FA) for Admin users (toggleable via ADMIN_2FA_ENABLED)
            if ($user->user_type === 'admin') {
                if (config('auth.admin_2fa_enabled')) {
                    $otp = (string) rand(100000, 999999);
                    OtpVerification::updateOrCreate(
                        ['user_id' => $user->id, 'otp_type' => 'admin_2fa'],
                        [
                            'otp' => $otp,
                            'expires_at' => Carbon::now()->addMinutes(10),
                        ]
                    );

                    session([
                        'admin_2fa_pending' => true,
                        'admin_2fa_user_id' => $user->id,
                        'admin_2fa_email' => $user->email,
                    ]);

                    $adminName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: 'Admin';
                    $htmlBody = "<p>Hello {$adminName},</p>"
                        . "<p>Your 6-digit login verification code for the Localio Admin Dashboard is:</p>"
                        . "<div style='font-size: 28px; font-weight: bold; letter-spacing: 6px; padding: 12px 20px; background: #f0f7ff; color: #003f7d; border-radius: 8px; display: inline-block; margin: 15px 0;'>" . $otp . "</div>"
                        . "<p>This code will expire in 10 minutes. If you did not initiate this login attempt, please secure your account immediately.</p>";

                    try {
                        MailService::sendRaw($user->email, 'Localio Admin Login Verification Code', $htmlBody);
                    } catch (\Throwable $e) {
                        Log::error('Admin 2FA email delivery failed: ' . $e->getMessage());
                    }
                    Log::info("=== ADMIN 2FA OTP FOR {$user->email}: {$otp} ===");

                    Auth::logout();

                    return redirect()->route('admin.2fa.show')->with('success', 'A 6-digit verification code has been sent to your registered email address.');
                }

                session()->forget(['admin_2fa_pending', 'admin_2fa_user_id', 'admin_2fa_email']);
                if (session()->has('url.intended') && str_contains((string) session('url.intended'), 'admin/verify-2fa')) {
                    session()->forget('url.intended');
                }
                Log::info("Admin #{$user->id} ({$user->email}) logged in without 2FA from IP " . $request->ip());

                return redirect()->intended(route('admin_dashboard'))->with('success', 'Welcome Admin!');
            }

            $isFromModal = $request->has('is_modal') || session('register_from_modal') || session()->has('pending_review_business_id');

            // Store intended URL in session if passed from form
            if ($request->filled('url_intended')) {
                session(['url.intended' => $request->input('url_intended')]);
            }

            // Redirect to intended if set
            if (session()->has('url.intended')) {
                return redirect()->intended();
            }

            if ($isFromModal) {
                return redirect()->back();
            }

            switch ($user->user_type) {
                case 'user':
                    return redirect()->route('user-dashboard', ['locale' => session('lang_code', 'en-us')]);
                case 'vendor':
                    return redirect()->route('vendor-overview', ['locale' => session('lang_code', 'en-us')]);
                default:
                    Auth::logout();
                    return redirect()->route('login')->with('error', static_text('error_auth_invalid_credentials') ?: 'Invalid email or password.');
            }
        }

        RateLimiter::hit($throttleKey, 600);
        return redirect()->back()->with('error', static_text('error_auth_invalid_credentials') ?: 'Invalid email or password.');
    }

    public function registerDetailsForm()
    {
        $email = session('register_email');
        if (!$email) {
            return redirect()->route('login', ['locale' => session('lang_code', 'en-us')]);
        }
        
        $firstName = session('register_first_name', '');
        $lastName = session('register_last_name', '');

        return view('Authentication.register_details', compact('email', 'firstName', 'lastName'));
    }

    public function registerDetailsStore(Request $request)
    {
        $email = session('register_email');
        $password = session('register_password');

        if (!$email || !$password) {
            return redirect()->route('login', ['locale' => session('lang_code', 'en-us')])->with('error', static_text('error_auth_session_expired') ?: 'Session expired. Please try again.');
        }

        $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'job_title' => 'required|string|max:255',
            'company_size' => 'required|string|max:255',
            'accept_terms' => 'accepted',
            'promotional_emails' => 'nullable|boolean',
            'g-recaptcha-response' => ['required', new Recaptcha('register')],
        ],[
            'accept_terms.accepted' => 'You must agree to the Terms of service and Privacy policy.',
            'g-recaptcha-response.required' => 'Security check token is missing. Please refresh and try again.',
        ]);
                

        $country_code = Language::where('lang_code', session('lang_code'))->first();

        $user = new User();
        $user->first_name = $request->first_name;
        $user->last_name = $request->last_name;
        $user->email = $email;
        $user->password = Hash::make($password);
        $user->job_title = $request->job_title;
        $user->company_size = $request->company_size;
        $user->promotional_emails = $request->boolean('promotional_emails');
        $user->country_id = $country_code ? $country_code->country_id : null;
        $user->user_type = 'user';
        $user->status = 'active';
        $user->save();

        if ($user) {
            Auth::login($user);

            MailService::sendTemplate('welcome_email', $user->email, [
                'name' => trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')),
                'email' => $user->email,
                'login_url' => url('/' . (app()->getLocale() ?? 'en-us') . '/login'),
            ], $user->country_id ?? 1, $user);

            $isFromModal = session('register_from_modal', false) || session()->has('pending_review_business_id');

            // Clear session data
            session()->forget(['register_email', 'register_password', 'register_first_name', 'register_last_name', 'register_is_google', 'register_from_modal', 'register_profile_needed']);

            // Create token and store in session
            $token = $user->createToken('user_token')->plainTextToken;
            session([
                'api_token' => $token,
                'user_id' => $user->id,
            ]);

            if (session()->has('url.intended')) {
                return redirect()->intended();
            }

            if ($isFromModal) {
                // If HTTP_REFERER is available and not the standalone sign-in details page, redirect back there
                $referer = request()->headers->get('referer');
                if ($referer && !str_contains($referer, '/sign-in/details') && !str_contains($referer, '/register/details')) {
                    return redirect()->to($referer)->with('success', 'Successfully registered!');
                }
                return redirect()->back()->with('success', 'Successfully registered!');
            }

            return redirect()->intended(route('user-dashboard', ['locale' => session('lang_code', 'en-us')]))->with('success', 'Successfully registered!');
        } else {
            return redirect()->back()->withErrors(['error' => static_text('error_auth_registration_failed') ?: 'Registration failed. Please try again.']);
        }
    }

    public function clearRegistrationSession()
    {
        session()->forget(['register_email', 'register_password', 'register_first_name', 'register_last_name', 'register_is_google', 'register_from_modal', 'register_profile_needed']);
        return response()->json(['status' => 'success']);
    }

    public function register()
    {
        $countries = Country::all();

        return view('Authentication.register',compact('countries'));
    }
    public function registerProcc(Request $request)
    {

        $validated = $request->validate([
            'first_name' => 'required',
            'last_name'  => 'required',
            'email' => 'required|email|unique:users,email',
            'password' => ['required', 'string', \Illuminate\Validation\Rules\Password::min(8)->letters()->mixedCase()->numbers()->symbols()],
            'job_title' => 'required|string|max:191',
            'g-recaptcha-response' => ['required', new Recaptcha('register')],
            // 'country_id' => 'required',
        ], [
            'g-recaptcha-response.required' => 'Security check token is missing. Please refresh and try again.',
        ]);

        $country_code =Language::where('lang_code',session('lang_code'))->first();


        if($validated){
            $user = new User();
            $user->first_name = $request->first_name;
            $user->last_name  = $request->last_name;
            $user->email      = $request->email;
            $user->password   = Hash::make($request->password);
            $user->job_title  = $request->job_title;
            $user->country_id    = $country_code->country_id;
            $user->save();
            if ($user) {
                Auth::login($user);


                // Create token and store in session
                $token = $user->createToken('user_token')->plainTextToken;
                session([
                    'api_token' => $token,
                    'user_id' => $user->id,
                ]);
                if (session()->has('pending_review_business_id')) {
                    $referer = request()->headers->get('referer');
                    if ($referer) {
                        return redirect()->to($referer)->with('success', 'Successfully registered!');
                    }
                    return redirect()->back()->with('success', 'Successfully registered!');
                }
                return redirect()->route('user-dashboard', ['locale' => session('lang_code', 'en-us')])->with('success','Success full Register');
            } else {
                return redirect()->back()->withErrors(['error' => static_text('error_auth_failed') ?: 'Authentication failed.']);
            }
        }
    }


    public function logout() {
        Auth::logout();
        Session::flush();
        Artisan::call('cache:clear');
        Artisan::call('config:clear');
        Artisan::call('route:clear');
        Artisan::call('view:clear');

        return redirect()->route('home')->with('success', "You have logged out successfully");
    }
    public function forgotPassword()
    {
        return view('Authentication.forgot_password');
    }
    public function forgotProcc(Request $request)
    {
        // dd($request->all());
        $request->validate([
            'email' => 'required|email',
        ]);
        $user = User::where('email', $request->email)->first();

        session(['reset_email' => $request->email]);
        if (!$user) {
            return redirect()->back()->with('error', static_text('error_auth_user_not_found') ?: 'User not found.');
        }
        $otp = rand(123456, 999999);
        $data['otp'] = $otp;
        $verification = [
            'user_id' => $user->id,
            'otp' => $otp,
            'otp_type' => "forgotpassword",
            'expires_at' => Carbon::now()->addMinutes(5)
        ];
        OtpVerification::updateOrCreate(
            ['user_id' => $user->id, 'otp_type' => 'forgotpassword'],
            $verification
        );
        $template = MailTemplate::getByKey('forget_password', getCurrentLanguageID());

    if ($template) {
        $templateModel = MailTemplate::find($template['id']);
        if ($templateModel) {
            $rendered = $templateModel->renderTemplate(1, $data);
            Log::info('Template test results:', [
                'original_template' => $template,
                'rendered_subject' => $rendered['subject'],
                'rendered_body' => $rendered['body'],
                'otp_in_rendered' => strpos($rendered['body'], $otp) !== false ? 'YES' : 'NO'
            ]);
        }
    }
    $data['name'] = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: 'User';
    $data['email'] = $user->email;

    try {
        Mail::to($request->email)->send(new ForgetPasswordMail($data, getCurrentLanguageID()));
        return redirect('/otp-confirm')->with('success', 'OTP has been sent to your email');
    } catch (\Throwable $e) {
        \Illuminate\Support\Facades\Log::error('Failed to send forget password email: ' . $e->getMessage(), [
            'email' => $request->email,
            'otp' => $otp,
        ]);
        \Illuminate\Support\Facades\Log::info("=== PASSWORD RESET OTP FOR {$request->email}: {$otp} ===");

        return redirect()->back()->with('error', 'Unable to send email: ' . $e->getMessage() . '. Please verify your SMTP settings in .env.');
    }
    }
    public function otpConfirm()
    {
        return view('Authentication.get_opt');
    }
    public function optProcc(Request $request)
    {
    //    dd($request->all());
        $request->validate([
            'otp' => 'required|digits:6', // Assuming OTP is a 6-digit number
        ]);

        $otp = $request->otp;

        $verificationExists = OtpVerification::where('otp', $otp)
                                            ->where('expires_at', '>=', Carbon::now()->subMinutes(5))
                                            ->first();

        if (!$verificationExists) {
            return redirect()->back()->with('error', static_text('error_auth_otp_invalid') ?: 'Your OTP is not correct or has expired.');
        }

        $verificationExists->update([
            'expires_at' => Carbon::now()->subMinutes(5)
        ]);

        return redirect('/new-password')->with('success' ,'Your OTP is confirmed');
    }
    public function newPassword()
    {
        return view('Authentication.new_password');
    }
    public function newPasswordProcc(Request $request)
     {
       $email = session('reset_email');

       $lang = app()->getLocale();

       $request->validate([
            'password' => ['required', 'confirmed', \Illuminate\Validation\Rules\Password::min(8)->letters()->mixedCase()->numbers()->symbols()],
        ]);
        $user = User::where('email', $email)->first();

        if (!$user) {
            return redirect()->back()->with('error', static_text('error_auth_user_not_found') ?: 'User not found.');
        }

        $password = Hash::make($request->password);
        $remember = $request->has('remember');
        $user->password = $password;
        $user->save();

        MailService::sendTemplate('password_changed', $user->email, [
            'name' => trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')),
            'support_url' => url('/' . (app()->getLocale() ?? 'en-us') . '/contact'),
        ], $user->country_id ?? 1, $user);

        if (Auth::attempt(['email' => $email, 'password' => $request->password],$remember)) {
            // If authentication is successful, check user role
        if (Auth::user()->user_type == 'admin') {
            return redirect("/{$lang}/admin-dashboard")->with('success', 'Your new password has been created successfully');
        } elseif (Auth::user()->user_type === 'user') {
            return redirect("/{$lang}/user-dashboard")->with('success', 'Your new password has been created successfully');
            }
        }
        return redirect()->back()->with('error', static_text('error_auth_failed') ?: 'Failed to authenticate user.');
    }
    public function redirectToGoogle()
    {
        // return Socialite::driver('google')->redirect();
        return Socialite::driver('google')
        ->scopes(['openid', 'profile', 'email'])
        ->with(['prompt' => 'select_account'])
        ->redirect();

    }

    public function handleGoogleCallback()
    {
        // Get the current locale
        $lang = app()->getLocale();

        try {
            // Retrieve the user information from Google
            $googleUser = Socialite::driver('google')->user();
        } catch (\Exception $e) {
            // Redirect back to the login page if authentication fails
            return redirect("/{$lang}/login")->with('error', 'Google authentication failed.'.$e->getMessage());
        }

        // Check if the user already exists in the database
        $existingUser = User::where('email', $googleUser->email)->first();

        if ($existingUser) {
            // Log in the existing user
            Auth::login($existingUser);
            $user = auth()->user();
            $redirectUrl = $this->redirectUser($user, $lang);
        } else {
            // Handle the case where the user does not exist
            list($firstName, $lastName) = explode(' ', $googleUser->name . ' ', 2);
            session([
                'register_email' => $googleUser->email,
                'register_password' => \Illuminate\Support\Str::random(16),
                'register_first_name' => trim($firstName),
                'register_last_name' => trim($lastName),
                'register_is_google' => true,
            ]);
            $redirectUrl = "/{$lang}/register/details";
        }

        return view('Authentication.google_popup_view', [
            'redirectUrl' => $redirectUrl
        ]);

    }

    // Helper function to redirect based on user type

    // private function redirectUser($user, $lang)
    // {
    //     if ($user->user_type === 'admin') {
    //         return redirect("/{$lang}/admin-dashboard")->with('success', 'Successfully logged in! Welcome, Admin.');
    //     } elseif ($user->user_type === 'user') {
    //         return redirect("/{$lang}/user-dashboard")->with('success', 'Successfully logged in.');
    //     } else {
    //         abort(404); // Handle unexpected user types
    //     }
    // }


    private function redirectUser($user, $lang)
    {
        if ($user->user_type === 'admin') {
            return "/{$lang}/admin-dashboard";
        } elseif ($user->user_type === 'user') {
            return "/{$lang}/user-dashboard";
        } else {
            abort(404);
        }
    }


    // neeraj code login with facebook
    public function redirectToFacebook()
    {
        return Socialite::driver('facebook')->redirect();
    }
    public function handleFacebookCallback()
    {
        // Get the current locale
        $lang = app()->getLocale();

        try {
            // Retrieve the user information from Facebook
            $facebookUser = Socialite::driver('facebook')->user();
        } catch (\Exception $e) {
            // Log the exception message
            \Log::error('Facebook authentication error: ' . $e->getMessage());

            // Redirect back to the login page if authentication fails
            return redirect("/{$lang}/login")->with('error', static_text('error_auth_social_failed') ?: 'Facebook authentication failed.');
        }

        // Log the returned user data for debugging
        \Log::info('Facebook User Data:', (array) $facebookUser);

        // Check if the user object is not null and has the necessary properties
        if (is_null($facebookUser) || !property_exists($facebookUser, 'email')) {
            return redirect("/{$lang}/login")->with('error', 'Unable to retrieve user data from Facebook.');
        }

        // Check if the user already exists in the database
        $existingUser = User::where('email', $facebookUser->email)->first();

        if ($existingUser) {
            // Log in the existing user
            Auth::login($existingUser);
        } else {
            // Create a new user if they do not exist
            list($firstName, $lastName) = explode(' ', $facebookUser->name . ' ', 2);
            $newUser = User::create([
                'first_name' => trim($firstName), // Use trim to avoid any leading/trailing spaces
                'last_name' => trim($lastName), // Last name may be empty if only one name is given
                'email' => $facebookUser->email,
                'user_type' => 'user', // Default user type
                'password' => Hash::make($facebookUser->email), // Generate a random password
            ]);

            // Log in the newly created user
            Auth::login($newUser);

            MailService::sendTemplate('welcome_email', $newUser->email, [
                'name' => trim(($newUser->first_name ?? '') . ' ' . ($newUser->last_name ?? '')),
                'email' => $newUser->email,
                'login_url' => url('/' . (app()->getLocale() ?? 'en-us') . '/login'),
            ], $newUser->country_id ?? 1, $newUser);
        }

        // Get the logged-in user
        $user = auth()->user();

        // Redirect based on user type
        return $this->redirectUserRole($user, $lang);
    }

    // Helper function to redirect based on user type
    private function redirectUserRole($user, $lang)
    {
        if ($user->user_type === 'admin') {
            return redirect("/{$lang}/admin-dashboard")->with('success', 'Successfully logged in! Welcome, Admin.');
        } elseif ($user->user_type === 'user') {
            return redirect("/{$lang}/user-dashboard")->with('success', 'Successfully logged in.');
        } else {
            abort(404); // Handle unexpected user types
        }
    }



    //******************* Vendor Registration functions ********************//

    // public function vendorRegisterForm()
    // {
    //     $countries = Country::all();

    //     return view('Authentication.vendor_register',compact('countries'));
    // }

    // public function vendorRegisterProcess(Request $request)
    // {
    //     $lang = app()->getLocale();
    //     // Validate incoming data
    //     $request->validate([
    //         'first_name'    => 'required',
    //         'last_name'     => 'required',
    //         'job_title'     => 'required',
    //         'business_email'=> 'required|email',
    //         'password' => 'required|min:6',
    //         'business_phone'=> 'required|digits:10',
    //         'country_id'    => 'required',
    //         'company_name'  => 'required',
    //         'company_size'  => 'required',
    //     ]);

    //     // Create and save the User record
    //     $user = new User();
    //     $user->first_name = $request->first_name;
    //     $user->last_name  = $request->last_name;
    //     $user->email      = $request->business_email;
    //     $user->password   = Hash::make($request->password);
    //     $user->number     = $request->business_phone;
    //     $user->country_id = $request->country_id;
    //     $user->user_type  = 'vendor'; // Assign the user type as 'vendor'
    //     $user->save();

    //     // Create and save the MetaVendor record, associate with the created User
    //     $vendor = new MetaVendor();
    //     $vendor->user_id       = $user->id; // Fix this assignment
    //     $vendor->job_title     = $request->job_title;
    //     $vendor->company_name  = $request->company_name; // Fixed the typo in company_name
    //     $vendor->company_size  = $request->company_size;
    //     $vendor->product_name  = $request->product_name ?? null;
    //     $vendor->product_url   = $request->product_url ?? null;
    //     $vendor->website_url   = $request->website_url ?? null;
    //     $vendor->save();
    //     Auth::login($user);
    //     $locale = app()->getLocale(); // Get the locale

    //     return redirect()->route('vendor-overview', ['locale' => $locale])
    //         ->with('success', 'Registration successfully done');
    // }




    /**
     * Redirect cleanly away from admin 2FA endpoints when the feature is disabled.
     */
    private function disabledAdmin2faRedirect()
    {
        session()->forget(['admin_2fa_pending', 'admin_2fa_user_id', 'admin_2fa_email']);
        if (Auth::check() && Auth::user()->user_type === 'admin') {
            return redirect()->route('admin_dashboard');
        }
        return redirect()->route('login');
    }

    /**
     * Show the Admin 2FA verification screen.
     */
    public function showAdmin2faForm()
    {
        if (!config('auth.admin_2fa_enabled')) {
            return $this->disabledAdmin2faRedirect();
        }
        if (!session('admin_2fa_pending') || !session('admin_2fa_user_id')) {
            return redirect()->route('login');
        }
        return view('Authentication.admin_2fa');
    }

    /**
     * Verify the 6-digit Admin 2FA code.
     */
    public function verifyAdmin2fa(Request $request)
    {
        if (!config('auth.admin_2fa_enabled')) {
            return $this->disabledAdmin2faRedirect();
        }
        if (!session('admin_2fa_pending') || !session('admin_2fa_user_id')) {
            return redirect()->route('login')->with('error', 'Session expired. Please log in again.');
        }

        $request->validate([
            'otp' => 'required|digits:6',
        ]);

        $userId = session('admin_2fa_user_id');
        $throttleKey = 'admin_2fa_' . $userId . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $minutes = max(1, (int) ceil($seconds / 60));
            return redirect()->back()->with('error', "Too many invalid code attempts. Please wait {$minutes} minute(s) before trying again.");
        }

        $verification = OtpVerification::where('user_id', $userId)
            ->where('otp_type', 'admin_2fa')
            ->where('otp', $request->otp)
            ->where('expires_at', '>', Carbon::now())
            ->first();

        if (!$verification) {
            RateLimiter::hit($throttleKey, 600);
            return redirect()->back()->with('error', 'Invalid or expired verification code.');
        }

        RateLimiter::clear($throttleKey);
        $verification->delete();

        $user = User::find($userId);
        if (!$user || $user->user_type !== 'admin') {
            session()->forget(['admin_2fa_pending', 'admin_2fa_user_id', 'admin_2fa_email']);
            return redirect()->route('login')->with('error', 'Access denied.');
        }

        Auth::login($user);
        session()->forget(['admin_2fa_pending', 'admin_2fa_user_id', 'admin_2fa_email']);
        session(['admin_2fa_verified' => true]);

        $token = $user->createToken('user_token')->plainTextToken;
        session([
            'api_token' => $token,
            'user_id' => $user->id,
        ]);

        Log::info("Admin #{$user->id} ({$user->email}) successfully authenticated with 2FA from IP " . $request->ip());
        return redirect()->route('admin_dashboard')->with('success', 'Welcome Admin!');
    }

    /**
     * Resend a fresh 6-digit Admin 2FA code.
     */
    public function resendAdmin2fa(Request $request)
    {
        if (!config('auth.admin_2fa_enabled')) {
            return $this->disabledAdmin2faRedirect();
        }
        if (!session('admin_2fa_pending') || !session('admin_2fa_user_id')) {
            return redirect()->route('login');
        }

        $userId = session('admin_2fa_user_id');
        $resendKey = 'admin_resend_2fa_' . $userId;

        if (RateLimiter::tooManyAttempts($resendKey, 1)) {
            return redirect()->back()->with('error', 'Please wait 60 seconds before requesting a new code.');
        }

        RateLimiter::hit($resendKey, 60);

        $user = User::find($userId);
        if (!$user) {
            return redirect()->route('login');
        }

        $otp = (string) rand(100000, 999999);
        OtpVerification::updateOrCreate(
            ['user_id' => $user->id, 'otp_type' => 'admin_2fa'],
            [
                'otp' => $otp,
                'expires_at' => Carbon::now()->addMinutes(10),
            ]
        );

        $adminName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: 'Admin';
        $htmlBody = "<p>Hello {$adminName},</p>"
            . "<p>Your new 6-digit verification code to access the Localio Admin Dashboard is:</p>"
            . "<div style='font-size: 28px; font-weight: bold; letter-spacing: 6px; padding: 12px 20px; background: #f0f7ff; color: #003f7d; border-radius: 8px; display: inline-block; margin: 15px 0;'>" . $otp . "</div>"
            . "<p>This code will expire in 10 minutes.</p>";

        try {
            MailService::sendRaw($user->email, 'Localio Admin Login Verification Code', $htmlBody);
        } catch (\Throwable $e) {
            Log::error('Admin 2FA email resend failed: ' . $e->getMessage());
        }
        Log::info("=== ADMIN 2FA OTP RESENT FOR {$user->email}: {$otp} ===");

        return redirect()->back()->with('success', 'A new 6-digit verification code has been sent to your registered email.');
    }
}
