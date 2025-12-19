<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Register a new user
     */
    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), User::validationRules());

        if ($validator->fails()) {
            return response()->json([
                'error' => [
                    'type' => 'VALIDATION_ERROR',
                    'description' => $validator->errors()->first()
                ]
            ], 400);
        }

        try {
            $user = new User();
            $user->name = trim($request->name);
            $user->username = $request->username;
            $user->email = strtolower($request->email);
            $user->gmail = strtolower($request->gmail);
            $user->password = $request->password; // Will be hashed by mutator
            
            // Set role (default to 'customer' if not provided or invalid)
            $role = $request->input('role', 'customer');
            if (!in_array($role, ['customer', 'seller', 'admin'])) {
                $role = 'customer';
            }
            $user->role = $role;
            
            // If registering as seller, set status to pending (requires admin approval)
            if ($role === 'seller') {
                $user->seller_status = 'pending';
            }
            
            // Generate verification token
            $verificationToken = $user->generateVerificationToken();
            $user->save();

            // Send verification email
            try {
            $this->sendVerificationEmail($user, $verificationToken);
                $message = 'Registration successful! Please check your email and click the activation link to activate your account.';
            } catch (\Exception $emailError) {
                \Log::error('Email sending failed: ' . $emailError->getMessage());
                $message = 'Registration successful! However, we could not send the verification email. Please contact support.';
            }

            return response()->json([
                'message' => $message,
                'user' => [
                    'id' => $user->id,
                    'username' => $user->username,
                    'email' => $user->email,
                    'name' => $user->name,
                    'role' => $user->role,
                    'seller_status' => $user->seller_status,
                    'email_verified' => (bool) $user->email_verified,
                ]
            ], 201);

        } catch (\Exception $e) {
            // Log the actual error for debugging
            \Log::error('Registration error: ' . $e->getMessage());
            
            // Check if it's a database constraint error (duplicate username/email)
            if (strpos($e->getMessage(), 'Duplicate entry') !== false || strpos($e->getMessage(), '1062') !== false) {
                return response()->json([
                    'error' => [
                        'type' => 'VALIDATION_ERROR',
                        'description' => 'Username or email already exists. Please use different credentials.'
                    ]
                ], 400);
            }
            
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Registration failed: ' . $e->getMessage()
                ]
            ], 500);
        }
    }

    /**
     * Login user
     */
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => [
                    'type' => 'VALIDATION_ERROR',
                    'description' => $validator->errors()->first()
                ]
            ], 400);
        }

        try {
            $user = User::where('username', $request->username)->first();

            if (!$user || !$user->checkPassword($request->password)) {
                return response()->json([
                    'error' => [
                        'type' => 'BAD_REQUEST',
                        'description' => 'Invalid credentials'
                    ]
                ], 400);
            }

            // Check if email is verified
            if (!$user->email_verified) {
                // Generate new verification token if expired
                if (!$user->verification_token || !$user->verification_expiry || $user->verification_expiry->isPast()) {
                    $verificationToken = $user->generateVerificationToken();
                    $user->save();
                    $this->sendVerificationEmail($user, $verificationToken);
                }

                return response()->json([
                    'error' => [
                        'type' => 'VERIFICATION_ERROR',
                        'description' => 'Please check your email and click the verification link to activate your account.'
                    ]
                ], 403);
            }

            // Create token
            $token = $user->createToken('auth_token')->plainTextToken;
            $user->token = $token;
            $user->save();

            return response()->json([
                'message' => 'Login successful',
                'access_token' => $token,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'role' => $user->role,
                    'seller_status' => $user->seller_status,
                    'profile_image' => $this->getStorageUrl($user->profile_image),
                    'email_verified' => (bool) $user->email_verified,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Login failed. Please try again.'
                ]
            ], 500);
        }
    }

    /**
     * Logout user
     */
    public function logout(Request $request)
    {
        try {
            $user = $request->user();
            if ($user) {
                $user->tokens()->delete();
                $user->token = null;
                $user->save();
            }

            return response()->json([
                'message' => 'Logout successful - token invalidated'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Logout failed'
                ]
            ], 500);
        }
    }

    /**
     * Request password reset (send OTP to Gmail)
     */
    public function requestPasswordReset(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'username' => 'required|string',
            'gmail' => 'required|email',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => [
                    'type' => 'VALIDATION_ERROR',
                    'description' => $validator->errors()->first(),
                ],
            ], 400);
        }

        try {
            $user = User::where('username', $request->username)
                        ->where('gmail', strtolower($request->gmail))
                        ->first();

            if (!$user) {
                return response()->json([
                    'error' => [
                        'type' => 'BAD_REQUEST',
                        'description' => 'User not found with that username and Gmail.',
                    ],
                ], 400);
            }

            // Generate OTP and save it
            $otp = $user->generateOTP();
            $user->save();

            try {
                Mail::raw(
                    "Hello {$user->name},\n\n"
                    . "Your Vegetable Management System password reset code is: {$otp}\n\n"
                    . "If you did not request this, please ignore this email.",
                    function ($message) use ($user) {
                        $message->to($user->gmail ?: $user->email)
                                ->subject('Password Reset Code - Vegetable Management System');
                    }
                );
            } catch (\Exception $emailError) {
                \Log::error('Password reset email failed: ' . $emailError->getMessage());
                // Even if email fails, we keep OTP; user can contact admin
            }

            return response()->json([
                'message' => 'A 6-digit code has been sent to your Gmail address.',
            ]);
        } catch (\Exception $e) {
            \Log::error('requestPasswordReset error: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to start password reset. Please try again.',
                ],
            ], 500);
        }
    }

    /**
     * Reset password using OTP
     */
    public function resetPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'username' => 'required|string',
            'gmail' => 'required|email',
            'otp' => 'required|digits:6',
            'password' => 'required|string|min:6|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => [
                    'type' => 'VALIDATION_ERROR',
                    'description' => $validator->errors()->first(),
                ],
            ], 400);
        }

        try {
            $user = User::where('username', $request->username)
                        ->where('gmail', strtolower($request->gmail))
                        ->where('otp', $request->otp)
                        ->first();

            if (!$user) {
                return response()->json([
                    'error' => [
                        'type' => 'BAD_REQUEST',
                        'description' => 'Invalid code or user details.',
                    ],
                ], 400);
            }

            // Update password (mutator will hash it)
            $user->password = $request->password;
            $user->clearOTP();
            $user->save();

            return response()->json([
                'message' => 'Password has been reset successfully. You can now login with your new password.',
            ]);
        } catch (\Exception $e) {
            \Log::error('resetPassword error: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to reset password. Please try again.',
                ],
            ], 500);
        }
    }

    /**
     * Verify email
     */
    public function verifyEmail(Request $request)
    {
        $token = $request->query('token');

        if (empty($token)) {
            return view('verify-email', [
                'success' => false,
                'message' => 'Invalid verification link. Please try logging in again.'
            ]);
        }

        $user = User::findByVerificationToken($token);

        if (!$user) {
            return view('verify-email', [
                'success' => false,
                'message' => 'Verification link has expired or is invalid. Please try logging in again.'
            ]);
        }

        // Mark email as verified
        $user->markEmailAsVerified();
        
        // Generate new token for immediate login
        $accessToken = $user->createToken('auth_token')->plainTextToken;
        $user->token = $accessToken;
        $user->save();

        return view('verify-email', [
            'success' => true,
            'message' => 'Account activated successfully! You can now login normally.',
            'token' => $accessToken,
            'user' => $user->toArray()
        ]);
    }

    /**
     * Send verification email
     */
    /**
     * Update user profile image
     */
    /**
     * Get absolute URL for storage file
     */
    private function getStorageUrl($path)
    {
        if (!$path) {
            return null;
        }
        
        // Use Laravel's Storage URL helper which handles symbolic links
        // This will generate: {APP_URL}/storage/{path}
        $url = Storage::disk('public')->url($path);
        
        // If the URL is relative, make it absolute
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            $baseUrl = config('app.url', 'https://vegetable.bytevortexz.com');
            $baseUrl = rtrim($baseUrl, '/');
            $url = $baseUrl . $url;
        }
        
        return $url;
    }

    public function updateProfileImage(Request $request)
    {
        try {
            $user = $request->user();
            
            $validator = Validator::make($request->all(), [
                'image' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:5120', // 5MB max
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'error' => [
                        'type' => 'VALIDATION_ERROR',
                        'description' => $validator->errors()->first()
                    ]
                ], 400);
            }

            // Delete old image if exists
            if ($user->profile_image) {
                Storage::disk('public')->delete($user->profile_image);
            }

            // Handle image upload
            $imageFile = $request->file('image');
            $filename = time() . '-' . uniqid() . '.' . $imageFile->getClientOriginalExtension();
            $path = $imageFile->storeAs('profiles', $filename, 'public');
            
            // Verify file was actually saved
            $fullPath = storage_path('app/public/' . $path);
            if (!file_exists($fullPath)) {
                \Log::error('Profile image file not found after upload', [
                    'path' => $path,
                    'fullPath' => $fullPath,
                    'storagePath' => storage_path('app/public')
                ]);
                return response()->json([
                    'error' => [
                        'type' => 'SERVER_ERROR',
                        'description' => 'File was not saved correctly'
                    ]
                ], 500);
            }
            
            $user->profile_image = $path;
            $user->save();

            $imageUrl = $this->getStorageUrl($path);
            
            // Log for debugging
            \Log::info('Profile image uploaded successfully', [
                'userId' => $user->id,
                'path' => $path,
                'fullPath' => $fullPath,
                'url' => $imageUrl,
                'fileExists' => file_exists($fullPath),
                'fileSize' => file_exists($fullPath) ? filesize($fullPath) : 0
            ]);
            
            return response()->json([
                'message' => 'Profile image updated successfully',
                'profile_image' => $imageUrl,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'profile_image' => $imageUrl,
                    'email_verified' => (bool) $user->email_verified,
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to update profile image: ' . $e->getMessage());
            return response()->json([
                'error' => [
                    'type' => 'SERVER_ERROR',
                    'description' => 'Failed to update profile image'
                ]
            ], 500);
        }
    }

    private function sendVerificationEmail($user, $token)
    {
        try {
            $verificationUrl = url("/verify-email?token={$token}");
            
            // Simple email sending (you can customize this)
            Mail::raw(
                "Hello {$user->name},\n\nPlease click the link below to verify your email:\n{$verificationUrl}\n\nThank you!",
                function ($message) use ($user) {
                    $message->to($user->email)
                           ->subject('Verify Your Email - Vegetable Management System');
                }
            );
            
            return true;
        } catch (\Exception $e) {
            \Log::error('Failed to send verification email: ' . $e->getMessage());
            return false;
        }
    }
}
