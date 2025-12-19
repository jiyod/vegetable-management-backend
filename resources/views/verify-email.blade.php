<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Verification</title>
    <style>
        body { 
            font-family: Arial, sans-serif; 
            text-align: center; 
            padding: 50px; 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); 
            color: white; 
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .container { 
            background: rgba(255,255,255,0.1); 
            padding: 30px; 
            border-radius: 15px; 
            backdrop-filter: blur(10px);
            max-width: 500px;
            width: 90%;
        }
        .error { color: #ff6b6b; }
        .success { color: #51cf66; }
        a { 
            color: #74c0fc; 
            text-decoration: none; 
            background: rgba(255,255,255,0.2);
            padding: 12px 24px;
            border-radius: 8px;
            display: inline-block;
            margin-top: 20px;
            transition: all 0.3s ease;
        }
        a:hover { 
            background: rgba(255,255,255,0.3);
            transform: translateY(-2px);
        }
        .btn { 
            background: #51cf66; 
            color: white; 
            padding: 12px 24px; 
            border-radius: 8px; 
            text-decoration: none; 
            display: inline-block; 
            margin-top: 20px;
            border: none;
            cursor: pointer;
            font-size: 16px;
            transition: all 0.3s ease;
        }
        .btn:hover { 
            background: #40c057;
            transform: translateY(-2px);
        }
        h1 { margin-bottom: 20px; }
        p { margin-bottom: 15px; line-height: 1.6; }
    </style>
</head>
<body>
    <div class="container">
        @if($success)
            <h1>🥕 Login Verified Successfully!</h1>
            <p class="success">{{ $message }}</p>
            <button class="btn" onclick="loginUser()">Continue to Dashboard</button>
        @else
            <h1>🥕 Email Verification Failed</h1>
            <p class="error">{{ $message }}</p>
            <a href="{{ url('/') }}">Return to Login</a>
        @endif
    </div>

    @if($success)
    <script>
        // Store the authentication token
        localStorage.setItem('authToken', '{{ $token }}');
        
        // Function to handle login
        function loginUser() {
            // Store user info
            const userInfo = @json($user);
            localStorage.setItem('currentUser', JSON.stringify(userInfo));
            
            // Redirect to dashboard
            window.location.href = '{{ url("/") }}';
        }
        
        // Automatically login and redirect after 2 seconds
        setTimeout(() => {
            loginUser();
        }, 2000);
        
        // If this is a popup window, close it after redirect
        if (window.opener) {
            setTimeout(() => {
                window.close();
            }, 3000);
        }
    </script>
    @endif
</body>
</html>
