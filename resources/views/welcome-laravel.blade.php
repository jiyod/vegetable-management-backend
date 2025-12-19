<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laravel</title>
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,600&display=swap" rel="stylesheet" />
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Figtree', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #333;
        }
        .container {
            text-align: center;
            background: white;
            padding: 60px 40px;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            max-width: 800px;
            margin: 20px;
        }
        .logo {
            font-size: 72px;
            font-weight: 600;
            color: #ff2d20;
            margin-bottom: 20px;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.1);
        }
        h1 {
            font-size: 48px;
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 20px;
        }
        .version {
            font-size: 24px;
            color: #667eea;
            margin-bottom: 30px;
            font-weight: 600;
        }
        .info {
            background: #f7fafc;
            padding: 30px;
            border-radius: 10px;
            margin: 30px 0;
            text-align: left;
        }
        .info-item {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #e2e8f0;
        }
        .info-item:last-child {
            border-bottom: none;
        }
        .info-label {
            font-weight: 600;
            color: #4a5568;
        }
        .info-value {
            color: #2d3748;
        }
        .links {
            margin-top: 40px;
            display: flex;
            gap: 20px;
            justify-content: center;
            flex-wrap: wrap;
        }
        .link {
            display: inline-block;
            padding: 12px 24px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-weight: 600;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .link:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.4);
        }
        .footer {
            margin-top: 40px;
            color: #718096;
            font-size: 14px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="logo">Laravel</div>
        <h1>Welcome to Laravel</h1>
        <div class="version">Version {{ app()->version() }}</div>
        
        <div class="info">
            <div class="info-item">
                <span class="info-label">Framework:</span>
                <span class="info-value">Laravel {{ app()->version() }}</span>
            </div>
            <div class="info-item">
                <span class="info-label">PHP Version:</span>
                <span class="info-value">{{ PHP_VERSION }}</span>
            </div>
            <div class="info-item">
                <span class="info-label">Server:</span>
                <span class="info-value">Hostinger</span>
            </div>
            <div class="info-item">
                <span class="info-label">Application:</span>
                <span class="info-value">Vegetable Management System</span>
            </div>
            <div class="info-item">
                <span class="info-label">Environment:</span>
                <span class="info-value">{{ app()->environment() }}</span>
            </div>
            <div class="info-item">
                <span class="info-label">URL:</span>
                <span class="info-value">{{ url('/') }}</span>
            </div>
        </div>

        <div class="links">
            <a href="https://laravel.com/docs" class="link" target="_blank">Documentation</a>
            <a href="https://laracasts.com" class="link" target="_blank">Laracasts</a>
            <a href="https://laravel-news.com" class="link" target="_blank">Laravel News</a>
            <a href="https://github.com/laravel/laravel" class="link" target="_blank">GitHub</a>
        </div>

        <div class="footer">
            <p>This is a Laravel application running on Hostinger.</p>
            <p style="margin-top: 10px;">Built with Laravel Framework</p>
        </div>
    </div>
</body>
</html>



