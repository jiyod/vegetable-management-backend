<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CorsMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Handle preflight OPTIONS request
        if ($request->getMethod() === 'OPTIONS') {
            $response = response('', 200);
        } else {
            $response = $next($request);
        }

        // Determine allowed origin
        $origin = $request->header('Origin');
        
        // Allow requests from:
        // 1. GitHub Pages (https://jiyod.github.io) - PRIMARY FRONTEND
        // 2. Cordova mobile apps (no Origin header or null)
        // 3. The backend server itself
        $allowedOrigins = [
            'https://jiyod.github.io',
            'https://jiyod.github.io/',
            config('app.url'),
            rtrim(config('app.url'), '/'),
        ];
        
        // Default: Use specific origin for security (GitHub Pages)
        $allowOrigin = 'https://jiyod.github.io';
        $allowCredentials = 'true';
        
        // Check if origin is in allowed list (for GitHub Pages)
        if ($origin && in_array($origin, $allowedOrigins)) {
            $allowOrigin = $origin;
            $allowCredentials = 'true';
        } 
        // For Cordova apps, Origin might be null, missing, or 'null' string
        elseif (!$origin || $origin === 'null' || $origin === 'file://' || empty($origin)) {
            // This is likely a Cordova app - allow all origins for mobile
            $allowOrigin = '*';
            $allowCredentials = 'false'; // Can't use credentials with wildcard
        }

        // Add CORS headers to ALL responses
        // Check if response is BinaryFileResponse (for file downloads)
        if ($response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse) {
            // For BinaryFileResponse, use setHeaders() method
            $response->headers->set('Access-Control-Allow-Origin', $allowOrigin);
            $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS, PATCH');
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With, Accept, Origin');
            $response->headers->set('Access-Control-Allow-Credentials', $allowCredentials);
            $response->headers->set('Access-Control-Max-Age', '86400');
        } else {
            // For regular responses, use header() method
            $response = $response
                ->header('Access-Control-Allow-Origin', $allowOrigin)
                ->header('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS, PATCH')
                ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With, Accept, Origin')
                ->header('Access-Control-Allow-Credentials', $allowCredentials)
                ->header('Access-Control-Max-Age', '86400');
        }

        return $response;
    }
}

