<?php

/**
 * Documented PHP SAPI multipart upload smoke test for F-07 closure.
 *
 * Launches a real temporary `php -S` HTTP server configured with controlled
 * `upload_max_filesize=128K` and `post_max_size=256K` limits, dispatches real
 * multipart/form-data requests over TCP to UploadMediaRequest, asserts the
 * expected 200 and 422 JSON responses, and cleans up all temporary artifacts.
 */
$projectRoot = dirname(__DIR__);
$sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if ($sock === false) {
    fwrite(STDERR, "Failed to bind ephemeral TCP port: {$errstr}\n");
    exit(1);
}
$addr = stream_socket_get_name($sock, false);
fclose($sock);
[, $port] = explode(':', $addr);

$routerFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sapi_smoke_router_'.bin2hex(random_bytes(8)).'.php';
$projectRootEscaped = var_export($projectRoot, true);

$routerCode = <<<PHP
<?php
\$projectRoot = {$projectRootEscaped};
require \$projectRoot . '/vendor/autoload.php';
\$app = require \$projectRoot . '/bootstrap/app.php';
\$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

\$baseRequest = \Illuminate\Http\Request::createFromGlobals();
\$uploadRequest = \App\Http\Requests\Admin\UploadMediaRequest::createFrom(\$baseRequest);
\$uploadRequest->setContainer(\$app);
\$uploadRequest->setRedirector(\$app->make('redirect'));
\$uploadRequest->setUserResolver(fn () => new \App\Models\User([
    'role' => 'super_admin',
    'is_active' => true,
]));
\$uploadRequest->headers->set('Accept', 'application/json');

try {
    \$uploadRequest->validateResolved();
    \$file = \$uploadRequest->file('image');
    if (\$file instanceof \Illuminate\Http\UploadedFile && \$file->isValid()) {
        http_response_code(200);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'filename' => \$file->getClientOriginalName(),
            'size' => \$file->getSize(),
        ]);
    } else {
        http_response_code(422);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => 'No valid image uploaded.',
            'errors' => ['image' => ['No valid image uploaded.']],
        ]);
    }
} catch (\Illuminate\Http\Exceptions\HttpResponseException \$e) {
    \$resp = \$e->getResponse();
    http_response_code(\$resp->getStatusCode());
    header('Content-Type: application/json');
    echo \$resp->getContent();
} catch (\Throwable \$e) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => \$e->getMessage()]);
}
PHP;

file_put_contents($routerFile, $routerCode);

$cmd = [
    PHP_BINARY,
    '-d', 'display_errors=0',
    '-d', 'upload_max_filesize=128K',
    '-d', 'post_max_size=256K',
    '-d', 'memory_limit=256M',
    '-S', "127.0.0.1:{$port}",
    $routerFile,
];

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];

$proc = proc_open($cmd, $descriptors, $pipes, $projectRoot);
if (! is_resource($proc)) {
    @unlink($routerFile);
    fwrite(STDERR, "Failed to spawn temporary php -S SAPI server.\n");
    exit(1);
}

$cleanup = function () use (&$proc, &$pipes, $routerFile) {
    if (is_resource($pipes[0] ?? null)) {
        fclose($pipes[0]);
    }
    if (is_resource($pipes[1] ?? null)) {
        fclose($pipes[1]);
    }
    if (is_resource($pipes[2] ?? null)) {
        fclose($pipes[2]);
    }
    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
    @unlink($routerFile);
};

// Wait for SAPI port readiness (up to 3s)
$ready = false;
for ($i = 0; $i < 30; $i++) {
    $fp = @fsockopen('127.0.0.1', (int) $port, $e1, $e2, 0.2);
    if (is_resource($fp)) {
        fclose($fp);
        $ready = true;
        break;
    }
    usleep(100000);
}

if (! $ready) {
    $cleanup();
    fwrite(STDERR, "Timed out waiting for temporary php -S SAPI server.\n");
    exit(1);
}

function postMultipart(string $url, string $filename, string $contentType, string $binaryPayload): array
{
    $boundary = '----DzuelsSapiSmoke'.bin2hex(random_bytes(8));
    $body = "--{$boundary}\r\n"
        ."Content-Disposition: form-data; name=\"image\"; filename=\"{$filename}\"\r\n"
        ."Content-Type: {$contentType}\r\n\r\n"
        .$binaryPayload."\r\n"
        ."--{$boundary}--\r\n";

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", [
                'Accept: application/json',
                "Content-Type: multipart/form-data; boundary={$boundary}",
                'Content-Length: '.strlen($body),
                'Connection: close',
            ]),
            'content' => $body,
            'ignore_errors' => true,
            'timeout' => 10,
        ],
    ]);

    $raw = @file_get_contents($url, false, $context);
    $statusLine = $http_response_header[0] ?? 'HTTP/1.1 000 Unknown';
    preg_match('/\s(\d{3})\s/', $statusLine, $matches);
    $status = isset($matches[1]) ? (int) $matches[1] : 0;

    return [$status, json_decode((string) $raw, true) ?? [], (string) $raw];
}

// Create real tiny GD WebP payload
$tinyTmp = tempnam(sys_get_temp_dir(), 'sapi_webp_');
$canvas = imagecreatetruecolor(64, 64);
imagewebp($canvas, $tinyTmp, 80);
imagedestroy($canvas);
$tinyWebp = (string) file_get_contents($tinyTmp);
@unlink($tinyTmp);

$baseUrl = "http://127.0.0.1:{$port}/upload";

// 1. Valid upload below upload_max_filesize & post_max_size -> 200
[$status1, $json1, $raw1] = postMultipart($baseUrl, 'tiny.webp', 'image/webp', $tinyWebp);
if ($status1 !== 200 || ($json1['success'] ?? false) !== true) {
    $cleanup();
    fwrite(STDERR, "SAPI Smoke Check #1 failed (expected 200 success=true), got {$status1}: {$raw1}\n");
    exit(1);
}

// 2. File > 128K (160 KB) but < 256K post_max_size -> PHP sets UPLOAD_ERR_INI_SIZE -> structured 422 JSON
[$status2, $json2, $raw2] = postMultipart($baseUrl, 'too-big-file.webp', 'image/webp', $tinyWebp.str_repeat("\0", 160 * 1024));
if ($status2 !== 422 || ($json2['success'] ?? true) !== false || ! str_contains((string) ($json2['message'] ?? ''), '128K')) {
    $cleanup();
    fwrite(STDERR, "SAPI Smoke Check #2 failed (expected 422 INI_SIZE 128K error), got {$status2}: {$raw2}\n");
    exit(1);
}

// 3. Payload > 256K post_max_size (320 KB) -> PHP truncates POST/FILES -> structured 422 JSON
[$status3, $json3, $raw3] = postMultipart($baseUrl, 'too-big-post.webp', 'image/webp', $tinyWebp.str_repeat("\0", 320 * 1024));
if ($status3 !== 422 || ($json3['success'] ?? true) !== false || ! str_contains((string) ($json3['message'] ?? ''), '256K')) {
    $cleanup();
    fwrite(STDERR, "SAPI Smoke Check #3 failed (expected 422 post_max_size 256K error), got {$status3}: {$raw3}\n");
    exit(1);
}

$cleanup();
echo "SAPI multipart upload smoke checks passed (3/3 assertions: valid=200, ini_size=422, post_max_size=422).\n";
exit(0);
