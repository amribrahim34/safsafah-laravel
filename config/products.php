<?php

return [
    'media' => [
        'max_images' => (int) env('PRODUCT_MAX_IMAGES', 10),
        'max_videos' => (int) env('PRODUCT_MAX_VIDEOS', 3),
        'max_files_per_request' => (int) env('PRODUCT_MEDIA_MAX_FILES_PER_REQUEST', 10),
        'max_image_size_kb' => (int) env('PRODUCT_IMAGE_MAX_KB', 5120), // 5 MB
        'max_video_size_kb' => (int) env('PRODUCT_VIDEO_MAX_KB', 51200), // 50 MB
        'allowed_image_extensions' => ['jpg', 'jpeg', 'png', 'webp'],
        'allowed_image_mimes' => ['image/jpeg', 'image/png', 'image/webp'],
        'allowed_video_extensions' => ['mp4', 'webm'],
        'allowed_video_mimes' => ['video/mp4', 'video/webm'],
        'disk' => 'public',
        'ffmpeg_bin' => env('FFMPEG_BIN', 'ffmpeg'),
        'ffprobe_bin' => env('FFPROBE_BIN', 'ffprobe'),
    ],
];
