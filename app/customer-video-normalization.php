<?php
declare(strict_types=1);

function normalizeCustomerMov(string $bytes, int $limitBytes): string
{
    $configured = getenv('QUOTES_FFMPEG_PATH');
    if ($configured === false || $configured === '') {
        $local = dirname(__DIR__) . '/config/local-ffmpeg.php';
        $configured = is_file($local) ? require $local : null;
    }
    $ffmpeg = is_string($configured) && $configured !== '' ? realpath($configured) : false;
    if ($ffmpeg === false || !is_file($ffmpeg) || !function_exists('proc_open')) {
        throw new InputError('MOV conversion is temporarily unavailable. Upload an MP4 or try again later.', 503);
    }
    $input = tmpfile();
    $output = tmpfile();
    if ($input === false || $output === false) {
        if (is_resource($input)) fclose($input);
        if (is_resource($output)) fclose($output);
        throw new RuntimeException('Unable to stage the account video.');
    }
    try {
        if (fwrite($input, $bytes) !== strlen($bytes) || !fflush($input)) {
            throw new RuntimeException('Unable to stage the account video.');
        }
        $source = stream_get_meta_data($input)['uri'];
        $target = stream_get_meta_data($output)['uri'];
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $command = [
            $ffmpeg, '-nostdin', '-hide_banner', '-loglevel', 'error', '-xerror', '-y',
            '-max_alloc', '134217728', '-filter_threads', '2',
            '-protocol_whitelist', 'file', '-f', 'mov', '-enable_drefs', '0', '-threads', '2', '-i', $source,
            '-map', '0:V:0', '-map', '0:a:0?', '-map_metadata', '-1', '-map_chapters', '-1',
            '-vf', 'scale=w=min(iw\,1920):h=min(ih\,1920):force_original_aspect_ratio=decrease:force_divisible_by=2',
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23', '-pix_fmt', 'yuv420p', '-threads', '2',
            '-c:a', 'aac', '-b:a', '128k', '-ac', '2', '-movflags', '+faststart', '-f', 'mp4', $target,
        ];
        $process = @proc_open($command, [
            ['file', $null, 'r'], ['file', $null, 'w'], ['file', $null, 'w'],
        ], $pipes, options: ['bypass_shell' => true]);
        if ($process === false) {
            throw new InputError('MOV conversion is temporarily unavailable. Upload an MP4 or try again later.', 503);
        }
        $deadline = hrtime(true) + 45_000_000_000;
        try {
            do {
                clearstatcache(true, $target);
                if (filesize($target) > $limitBytes) {
                    throw new InputError('The converted MP4 exceeds the 32 MB video limit. Choose a shorter clip.', 413);
                }
                $status = proc_get_status($process);
                if (!$status['running']) break;
                if (hrtime(true) >= $deadline) {
                    throw new InputError('MOV conversion took too long. Choose a shorter clip.');
                }
                usleep(50_000);
            } while (true);
        } finally {
            if ($status['running'] ?? true) proc_terminate($process, 9);
            $exitCode = proc_close($process);
        }
        $result = file_get_contents($target, false, null, 0, $limitBytes + 1);
        if (strlen($result ?: '') > $limitBytes) {
            throw new InputError('The converted MP4 exceeds the 32 MB video limit. Choose a shorter clip.', 413);
        }
        $code = $status['exitcode'] === -1 ? $exitCode : $status['exitcode'];
        if ($code !== 0 || !$result || (new finfo(FILEINFO_MIME_TYPE))->buffer($result) !== 'video/mp4') {
            throw new InputError('This MOV could not be converted. Try another clip or upload an MP4.');
        }
        return $result;
    } finally {
        fclose($input);
        fclose($output);
    }
}
