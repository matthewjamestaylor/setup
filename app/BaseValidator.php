<?php

declare(strict_types=1);

namespace Legends;

/**
 * Shared server-side validation machinery used by both public forms
 * (new-hire onboarding and the staff certification update).
 *
 * Holds the generic, security-sensitive parts — scalar rule checking,
 * upload processing (MIME sniffing, PDF copy, image re-encode with the
 * decode-bomb guard), and the drawn-signature pipeline — so they exist
 * exactly once. Form-specific field maps and cross-field rules live in
 * the concrete subclasses (Validator, CertValidator).
 */
abstract class BaseValidator
{
    protected array $errors = [];
    protected array $data   = [];
    protected array $files  = [];
    protected ?string $signature = null;

    public function __construct(protected array $uploadCfg, protected string $workDir)
    {
    }

    /** Validate raw $_POST / $_FILES; see concrete classes for the shape. */
    abstract public function validate(array $post, array $filesInput): array;

    protected function result(): array
    {
        return [
            'ok'        => $this->errors === [],
            'errors'    => $this->errors,
            'data'      => $this->data,
            'files'     => $this->files,
            'signature' => $this->signature,
        ];
    }

    /** Display label for a field (its spec label, else a prettified key). */
    protected function labelOf(string $key, array $spec = []): string
    {
        return (string) ($spec['label'] ?? ucwords(str_replace('_', ' ', $key)));
    }

    // ------------------------------------------------------------------ //
    // Scalar fields (driven by a key => rule-spec map)
    // ------------------------------------------------------------------ //
    protected function validateScalars(array $post, array $fields): void
    {
        foreach ($fields as $key => $spec) {
            $raw = $post[$key] ?? '';
            if (is_array($raw)) {
                $raw = '';
            }
            $rule = $spec['rule'];
            $max  = $spec['len'] ?? 200;
            $val  = Support::clean((string) $raw, $rule === 'textarea' ? 4000 : 300);
            if ($rule !== 'textarea') {
                $val = Support::oneLine($val);
            }

            $required = (bool) ($spec['required'] ?? false);
            $label    = $this->labelOf($key, $spec);

            // Empty handling (conditional requirements applied later).
            if ($val === '' && $rule !== 'checkbox') {
                if ($required) {
                    $this->fail($key, $label . ' is required.');
                }
                $this->data[$key] = '';
                continue;
            }

            switch ($rule) {
                case 'checkbox':
                    $this->data[$key] = ($raw === '1' || $raw === 'on' || $raw === 'true') ? '1' : '';
                    if ($required && $this->data[$key] !== '1') {
                        $this->fail($key, $label . ' must be acknowledged.');
                    }
                    break;

                case 'name':
                    if (!preg_match("/^[\p{L}][\p{L}\p{M}\s'.\-]{0,}$/u", $val)) {
                        $this->fail($key, $label . ' contains invalid characters.');
                    }
                    $this->store($key, $val, $max);
                    break;

                case 'text':
                case 'textarea':
                    $this->store($key, $val, $max);
                    break;

                case 'email':
                    $val = mb_strtolower($val);
                    if (!filter_var($val, FILTER_VALIDATE_EMAIL)) {
                        $this->fail($key, $label . ' is not a valid email address.');
                    }
                    $this->store($key, $val, 190);
                    break;

                case 'tel':
                    $d = Support::phoneDigits($val);
                    if (strlen($d) < 10 || strlen($d) > 15) {
                        $this->fail($key, $label . ' must be a valid phone number.');
                    }
                    $this->data[$key] = Support::formatPhone($val);
                    break;

                case 'postal':
                    $p = strtoupper(str_replace(' ', '', $val));
                    if (!preg_match('/^[ABCEGHJ-NPRSTVXY]\d[ABCEGHJ-NPRSTV-Z]\d[ABCEGHJ-NPRSTV-Z]\d$/', $p)) {
                        $this->fail($key, 'Postal Code must be a valid Canadian code (e.g. K1A 0B1).');
                    }
                    $this->data[$key] = substr($p, 0, 3) . ' ' . substr($p, 3, 3);
                    break;

                case 'date':
                    if (!Support::parseDate($val)) {
                        $this->fail($key, $label . ' must be a valid date (YYYY-MM-DD).');
                    }
                    $this->data[$key] = $val;
                    break;

                case 'dob':
                    $dt = Support::parseDate($val);
                    if (!$dt) {
                        $this->fail($key, 'Date of Birth must be a valid date (YYYY-MM-DD).');
                    } else {
                        $now = new \DateTimeImmutable('today');
                        $age = (int) $dt->diff($now)->y;
                        if ($dt > $now) {
                            $this->fail($key, 'Date of Birth cannot be in the future.');
                        } elseif ($age < 14) {
                            $this->fail($key, 'Employees must be at least 14 years old.');
                        } elseif ($age > 100) {
                            $this->fail($key, 'Please check the Date of Birth.');
                        }
                    }
                    $this->data[$key] = $val;
                    break;

                case 'sin':
                    $d = preg_replace('/\D+/', '', $val) ?? '';
                    if (strlen($d) !== 9 || !Support::luhn($d)) {
                        $this->fail($key, 'Social Insurance Number must be a valid 9-digit SIN.');
                    }
                    // Store digits only; display formatting happens in the PDF.
                    $this->data[$key] = $d;
                    break;

                case 'digits':
                    $d = preg_replace('/\D+/', '', $val) ?? '';
                    $need = $spec['digits'];
                    $okLen = is_array($need)
                        ? (strlen($d) >= $need[0] && strlen($d) <= $need[1])
                        : (strlen($d) === $need);
                    if (!$okLen) {
                        $desc = is_array($need) ? "{$need[0]}–{$need[1]} digits" : "{$need} digits";
                        $this->fail($key, $label . " must be {$desc}.");
                    }
                    $this->data[$key] = $d;
                    break;

                case 'time':
                    if (Support::parseTime($val) === null) {
                        $this->fail($key, $label . ' must be a valid time (HH:MM).');
                    }
                    $this->data[$key] = $val;
                    break;

                case 'hours':
                    if (!is_numeric($val) || (float) $val < 0 || (float) $val > 168) {
                        // Never do arithmetic on a non-numeric string (PHP 8 TypeError).
                        $this->fail($key, 'Desired hours must be between 0 and 168.');
                        $this->data[$key] = '';
                    } else {
                        $this->data[$key] = (string) (0 + $val);
                    }
                    break;

                case 'select':
                    $opts = $spec['options'] ?? [];
                    if (!array_key_exists($val, $opts)) {
                        $this->fail($key, 'Please choose a valid ' . $label . '.');
                    }
                    $this->data[$key] = $val;
                    break;

                case 'yesno':
                    $v = strtolower($val);
                    if (!in_array($v, ['yes', 'no'], true)) {
                        $this->fail($key, 'Please answer ' . $label . '.');
                        $this->data[$key] = '';
                    } else {
                        $this->data[$key] = $v;
                    }
                    break;

                default:
                    $this->store($key, $val, $max);
            }
        }
    }

    /** Lightweight value validator for repeatable fields. Returns [clean, ?error]. */
    protected function checkValue(string $rule, string $val, array $spec): array
    {
        if ($val === '') {
            return ['', null];
        }
        switch ($rule) {
            case 'name':
                if (!preg_match("/^[\p{L}][\p{L}\p{M}\s'.\-]{0,}$/u", $val)) {
                    return [$val, 'contains invalid characters'];
                }
                return [mb_substr($val, 0, $spec['len'] ?? 80), null];
            case 'email':
                $v = mb_strtolower($val);
                return filter_var($v, FILTER_VALIDATE_EMAIL) ? [$v, null] : [$v, 'is not a valid email address'];
            case 'tel':
                $d = Support::phoneDigits($val);
                return (strlen($d) >= 10 && strlen($d) <= 15) ? [Support::formatPhone($val), null] : [$val, 'must be a valid phone number'];
            case 'select':
                $opts = $spec['options'] ?? [];
                return array_key_exists($val, $opts) ? [$val, null] : [$val, 'is not a valid choice'];
            default:
                return [mb_substr($val, 0, $spec['len'] ?? 100), null];
        }
    }

    /** Effective (conditional) requiredness for a file field. */
    protected function isFileRequired(string $field, array $meta): bool
    {
        return (bool) ($meta['required'] ?? false);
    }

    // ------------------------------------------------------------------ //
    // Uploads (driven by a field => [label, kind, required] map)
    // ------------------------------------------------------------------ //
    protected function processUploads(array $filesInput, array $filesMap): void
    {
        $perFile  = (int) $this->uploadCfg['max_bytes_per_file'];
        $total    = (int) $this->uploadCfg['max_bytes_total'];
        $running  = 0;

        foreach ($filesMap as $field => $meta) {
            $f = $filesInput[$field] ?? null;
            $required = $this->isFileRequired($field, $meta);

            if (!$f || !isset($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) {
                if ($required) {
                    $this->fail($field, $meta['label'] . ' is required.');
                }
                continue;
            }
            if ($f['error'] !== UPLOAD_ERR_OK) {
                $this->fail($field, $meta['label'] . ' failed to upload (try a smaller file).');
                continue;
            }
            $tmp = (string) $f['tmp_name'];
            // In web context the file must be a genuine HTTP upload.
            if (PHP_SAPI !== 'cli' && !is_uploaded_file($tmp)) {
                $this->fail($field, $meta['label'] . ' upload could not be verified.');
                continue;
            }
            $size = (int) ($f['size'] ?? @filesize($tmp) ?: 0);
            if ($size <= 0) {
                $this->fail($field, $meta['label'] . ' appears to be empty.');
                continue;
            }
            if ($size > $perFile) {
                $this->fail($field, $meta['label'] . ' is too large (max ' . Support::bytesHuman($perFile) . ').');
                continue;
            }

            $ext = strtolower((string) pathinfo((string) $f['name'], PATHINFO_EXTENSION));
            $allowed = $meta['kind'] === 'image'
                ? $this->uploadCfg['allowed_image_ext']
                : $this->uploadCfg['allowed_doc_ext'];
            if (!in_array($ext, $allowed, true)) {
                $this->fail($field, $meta['label'] . ' must be one of: ' . implode(', ', $allowed) . '.');
                continue;
            }

            $mime = $this->detectMime($tmp);
            $isPdf   = $mime === 'application/pdf';
            $isImage = str_starts_with($mime, 'image/') && in_array($mime, ['image/jpeg', 'image/png', 'image/gif'], true);

            if ($meta['kind'] === 'image' && !$isImage) {
                $this->fail($field, $meta['label'] . ' must be a real image (PNG or JPG).');
                continue;
            }
            if ($meta['kind'] === 'doc' && !$isPdf && !$isImage) {
                $this->fail($field, $meta['label'] . ' must be a PDF or image.');
                continue;
            }

            // Prepare the stored copy in the working directory.
            $prepared = $isPdf
                ? $this->storePdf($field, $tmp, $ext)
                : $this->storeImage($field, $tmp, $meta['kind']);

            if ($prepared === null) {
                $this->fail($field, $meta['label'] . ' could not be processed. Please re-save and try again.');
                continue;
            }

            $running += $prepared['size'];
            if ($running > $total) {
                @unlink($prepared['path']);
                $this->fail($field, 'The combined size of your uploaded documents exceeds ' . Support::bytesHuman($total) . '. Please upload smaller/compressed files.');
                continue;
            }

            $prepared['field'] = $field;
            $prepared['label'] = $meta['label'];
            $prepared['kind']  = $meta['kind'];
            $this->files[$field] = $prepared;
        }
    }

    protected function detectMime(string $path): string
    {
        if (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            if ($fi) {
                $m = finfo_file($fi, $path) ?: '';
                finfo_close($fi);
                if ($m !== '') {
                    return strtolower($m);
                }
            }
        }
        $info = @getimagesize($path);
        if ($info && !empty($info['mime'])) {
            return strtolower($info['mime']);
        }
        $head = (string) @file_get_contents($path, false, null, 0, 5);
        if (str_starts_with($head, '%PDF-')) {
            return 'application/pdf';
        }
        return 'application/octet-stream';
    }

    protected function storePdf(string $field, string $tmp, string $ext): ?array
    {
        $head = (string) @file_get_contents($tmp, false, null, 0, 5);
        if (!str_starts_with($head, '%PDF-')) {
            return null;
        }
        $dest = $this->workDir . '/' . $field . '.pdf';
        if (!@copy($tmp, $dest)) {
            return null;
        }
        return ['path' => $dest, 'ext' => 'pdf', 'mime' => 'application/pdf', 'size' => (int) filesize($dest)];
    }

    protected function storeImage(string $field, string $tmp, string $kind): ?array
    {
        if (!function_exists('imagecreatetruecolor')) {
            // GD unavailable: store the original bytes with the correct label.
            $info = @getimagesize($tmp);
            [$ext, $mime] = match ($info[2] ?? IMAGETYPE_JPEG) {
                IMAGETYPE_PNG => ['png', 'image/png'],
                IMAGETYPE_GIF => ['gif', 'image/gif'],
                default       => ['jpg', 'image/jpeg'],
            };
            $dest = $this->workDir . '/' . $field . '.' . $ext;
            if (!@copy($tmp, $dest)) {
                return null;
            }
            return ['path' => $dest, 'ext' => $ext, 'mime' => $mime, 'size' => (int) filesize($dest)];
        }

        $info = @getimagesize($tmp);
        if (!$info) {
            return null;
        }
        [$w, $h] = $info;
        $type = $info[2];

        // GD decodes at ~8 bytes/pixel, so a modern phone photo (e.g. 48 MP)
        // can blow past a shared host's memory_limit and abort the request
        // with an uncatchable fatal. Guard before decoding: refuse absurd
        // dimensions outright, then make sure enough memory is available
        // (raising the limit if the host allows it).
        if ($w < 1 || $h < 1 || ($w * $h) > 80_000_000) {
            $this->fail($field, 'This photo\'s dimensions are too large to process. Please export it at a smaller size — around 2000 pixels on the long edge is plenty.');
            return null;
        }
        $needed = (int) (($w * $h) * 8 * 1.15) + (16 << 20); // src + resample overhead
        $limit  = Support::iniBytes((string) ini_get('memory_limit'));
        if ($limit > 0 && ($limit - memory_get_usage(true)) < $needed) {
            @ini_set('memory_limit', (string) (memory_get_usage(true) + $needed + (64 << 20)));
            $limit = Support::iniBytes((string) ini_get('memory_limit'));
            if ($limit > 0 && ($limit - memory_get_usage(true)) < $needed) {
                $this->fail($field, 'This photo is too large for the server to process (' . $w . '×' . $h . '). Please use a smaller photo — around 2000 pixels on the long edge is plenty.');
                return null;
            }
        }

        $src = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp),
            IMAGETYPE_PNG  => @imagecreatefrompng($tmp),
            IMAGETYPE_GIF  => @imagecreatefromgif($tmp),
            default        => null,
        };
        if (!$src) {
            return null;
        }

        $maxDim  = (int) $this->uploadCfg['image_max_dimension'];
        $quality = (int) $this->uploadCfg['image_jpeg_quality'];
        $scale = min(1.0, $maxDim / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $dst = imagecreatetruecolor($nw, $nh);
        // Flatten transparency onto white for JPEG output.
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $nw, $nh, $white);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);

        $dest = $this->workDir . '/' . $field . '.jpg';
        $ok = imagejpeg($dst, $dest, $quality);
        imagedestroy($dst);
        if (!$ok) {
            return null;
        }
        return ['path' => $dest, 'ext' => 'jpg', 'mime' => 'image/jpeg', 'size' => (int) filesize($dest)];
    }

    // ------------------------------------------------------------------ //
    // Drawn signature → PNG in workDir.
    // Preferred transport is a multipart file part (signature_file): web
    // application firewalls on shared hosts commonly 403 a large base64 blob
    // in a text field, but treat file parts as ordinary uploads. The legacy
    // data-URL text field (signature) is kept as a fallback.
    // ------------------------------------------------------------------ //
    protected function processSignature(array $post, array $files = []): void
    {
        $bin = null;
        $up = $files['signature_file'] ?? null;
        if (is_array($up) && ($up['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_string($up['tmp_name'] ?? null)) {
            if (($up['size'] ?? 0) > 600 * 1024) {
                $this->fail('signature', 'The signature is invalid or too large. Please sign again.');
                return;
            }
            $bin = @file_get_contents($up['tmp_name']);
        }

        if (!is_string($bin) || $bin === '') {
            $raw = (string) ($post['signature'] ?? '');
            if ($raw === '') {
                $this->fail('signature', 'A signature is required.');
                return;
            }
            if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $raw, $m)) {
                $this->fail('signature', 'The signature could not be read. Please sign again.');
                return;
            }
            $bin = base64_decode($m[1], true);
        }

        if (!is_string($bin) || strlen($bin) < 200 || strlen($bin) > 600 * 1024) {
            $this->fail('signature', 'The signature is invalid or too large. Please sign again.');
            return;
        }
        // PNG magic number.
        if (substr($bin, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            $this->fail('signature', 'The signature is not a valid image. Please sign again.');
            return;
        }
        $dest = $this->workDir . '/signature.png';
        if (@file_put_contents($dest, $bin) === false) {
            $this->fail('signature', 'The signature could not be saved. Please try again.');
            return;
        }
        $this->signature = $dest;
    }

    // ------------------------------------------------------------------ //
    protected function store(string $key, string $val, int $max): void
    {
        $this->data[$key] = mb_substr($val, 0, $max);
    }

    protected function fail(string $key, string $msg): void
    {
        // Keep the first error per field.
        if (!isset($this->errors[$key])) {
            $this->errors[$key] = $msg;
        }
    }
}
