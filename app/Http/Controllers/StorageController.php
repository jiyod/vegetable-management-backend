<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

class StorageController extends Controller
{
    /**
     * Serve storage files (profiles, vegetables, etc.)
     * This controller handles file serving when symbolic link doesn't exist
     */
    public function serve($path)
    {
        // Log that the controller is being called
        Log::info('StorageController::serve called', [
            'originalPath' => $path,
            'requestUri' => request()->getRequestUri(),
            'fullUrl' => request()->fullUrl()
        ]);
        
        try {
            // Decode URL-encoded path
            $path = urldecode($path);
            
            // Remove any query parameters
            $path = explode('?', $path)[0];
            
            // Build full file path
            $filePath = storage_path('app/public/' . $path);
            
            Log::info('StorageController processing file', [
                'cleanedPath' => $path,
                'filePath' => $filePath
            ]);
            
            // Security: prevent directory traversal
            $realPath = realpath($filePath);
            $storagePath = realpath(storage_path('app/public'));
            
            if (!$realPath || !$storagePath) {
                Log::warning('Storage path not found', [
                    'filePath' => $filePath,
                    'realPath' => $realPath,
                    'storagePath' => $storagePath
                ]);
                abort(404, 'File not found');
            }
            
            // Ensure the real path is within the storage directory
            if (strpos($realPath, $storagePath) !== 0) {
                Log::warning('Directory traversal attempt blocked', [
                    'requestedPath' => $path,
                    'realPath' => $realPath,
                    'storagePath' => $storagePath
                ]);
                abort(403, 'Access denied');
            }
            
            if (!file_exists($filePath) || !is_file($filePath)) {
                Log::warning('Storage file not found', [
                    'requestedPath' => $path,
                    'filePath' => $filePath,
                    'exists' => file_exists($filePath),
                    'isFile' => is_file($filePath)
                ]);
                abort(404, 'File not found');
            }
            
            // Get MIME type
            $mimeType = mime_content_type($filePath);
            if (!$mimeType) {
                // Fallback MIME types based on extension
                $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
                $mimeTypes = [
                    'jpg' => 'image/jpeg',
                    'jpeg' => 'image/jpeg',
                    'png' => 'image/png',
                    'gif' => 'image/gif',
                    'webp' => 'image/webp',
                ];
                $mimeType = $mimeTypes[$extension] ?? 'application/octet-stream';
            }
            
            // Add CORS headers for cross-origin requests (GitHub Pages frontend)
            return response()->file($filePath, [
                'Content-Type' => $mimeType,
                'Cache-Control' => 'public, max-age=31536000', // Cache for 1 year
                'Access-Control-Allow-Origin' => '*', // Allow all origins for images
                'Access-Control-Allow-Methods' => 'GET, HEAD, OPTIONS',
                'Access-Control-Allow-Headers' => 'Content-Type',
            ]);
        } catch (\Exception $e) {
            Log::error('Error serving storage file', [
                'path' => $path ?? 'unknown',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            abort(500, 'Error serving file');
        }
    }
}

