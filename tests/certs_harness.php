<?php
/**
 * Drives the real public/certs-submit.php with simulated superglobals.
 * Runs in test mode via APP_ENV=development, which skips Turnstile and
 * the time-trap and routes mail to the log/test recipient.
 *
 * Usage: php tests/certs_harness.php [valid|full|missing|nocerts|badpdf|sigfile]
 *
 * NOTE: run with config/config.php moved aside so the env vars below take
 * effect.
 */

$scenario = $argv[1] ?? 'valid';
$root = dirname(__DIR__);

putenv('APP_ENV=development');
putenv('APP_DEBUG=true');
putenv('PACKAGE_PASSPHRASE=dev-passphrase-please-change');
putenv('MAIL_TRANSPORT=log');
putenv('MAIL_LOG_DIR=' . $root . '/storage/mail');
putenv('MAIL_FROM_EMAIL=no-reply@example.test');
putenv('HR_EMAIL=hr@example.test');
putenv('CERTS_RECIPIENT=certs@example.test');
putenv('TURNSTILE_ENABLED=false');
putenv('MIN_SUBMIT_SECONDS=0');

$tmp = sys_get_temp_dir() . '/certsharness_' . bin2hex(random_bytes(3));
mkdir($tmp, 0700, true);

// fixtures
$s = imagecreatetruecolor(360, 110); imagefilledrectangle($s, 0, 0, 360, 110, imagecolorallocate($s, 255, 255, 255));
imageline($s, 15, 70, 320, 60, imagecolorallocate($s, 20, 20, 50)); imagepng($s, "$tmp/sig.png"); imagedestroy($s);
$sigDataUrl = 'data:image/png;base64,' . base64_encode(file_get_contents("$tmp/sig.png"));
// A real, parseable one-page PDF (ghostscript merges it into the package).
define('FPDF_FONTPATH', $root . '/vendor/fpdf/font/');
require $root . '/vendor/fpdf/fpdf.php';
$fp = new FPDF();
$fp->AddPage();
$fp->SetFont('Helvetica', '', 14);
$fp->Cell(0, 10, 'Test certificate page', 0, 1);
$fp->Output('F', "$tmp/doc.pdf");
// A deliberately broken "PDF" for exercising the ZIP fallback.
file_put_contents("$tmp/broken.pdf", "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");

$future = (new DateTimeImmutable('+3 years'))->format('Y-m-d');
$docPart = fn() => ['name' => 'doc.pdf', 'type' => 'application/pdf', 'tmp_name' => "$tmp/doc.pdf", 'error' => 0, 'size' => filesize("$tmp/doc.pdf")];

$post = [
    'privacy_ack' => '1',
    'first_name' => 'Robin', 'middle_name' => 'K', 'last_name' => "D'Souza-Lee",
    'primary_email' => 'robin@example.com', 'mobile_phone' => '+1 (416) 555-0142',
    'position' => 'Server',
    'smartserve_has' => 'yes',
    'smartserve_cert_id' => 'SS-12345', 'smartserve_issued' => '2024-06-01', 'smartserve_expiry' => $future,
    'foodsafety_has' => 'no',
    'permit_has' => 'no',
    'declaration_ack' => '1',
    'employee_name' => "Robin D'Souza-Lee", 'signature_date' => date('Y-m-d'),
    'signature' => $sigDataUrl,
];

$files = [
    'smartserve_document' => $docPart(),
];

if ($scenario === 'full') {
    // Both named certs, two "other" certifications, and an EXPIRED work
    // permit (IRCC letter chain) — every conditional branch at once.
    $post['foodsafety_has'] = 'yes';
    $post['foodsafety_cert_id'] = 'FS-55555';
    $post['foodsafety_issued'] = '2023-09-10';
    $post['foodsafety_expiry'] = $future;
    $post['foodsafety_provider'] = 'Toronto Training Institute';
    $files['foodsafety_document'] = $docPart();

    $post['other_1_name'] = 'Standard First Aid & CPR-C';
    $post['other_1_provider'] = 'Canadian Red Cross';
    $post['other_1_cert_id'] = 'FA-2024-889';
    $post['other_1_issued'] = '2024-03-15';
    $post['other_1_expiry'] = $future;
    $files['other_1_document'] = $docPart();

    $post['other_2_name'] = 'WHMIS 2015';
    $post['other_2_issued'] = '2024-02-01'; // no expiry, no ID — both optional
    $files['other_2_document'] = $docPart();

    $post['permit_has'] = 'yes';
    $post['permit_type'] = 'work';
    $post['permit_number'] = 'P123456789';
    $post['permit_issued'] = '2024-01-15';
    $post['permit_expiry'] = (new DateTimeImmutable('-10 days'))->format('Y-m-d'); // expired → IRCC
    $post['ircc_letter_id'] = 'IRCC-2026-778899';
    $files['permit_document'] = $docPart();
    $files['ircc_document']   = $docPart();
}
if ($scenario === 'missing') {
    // Smart Serve held but no details/upload; a half-filled "other" row with
    // no name or document; permit=yes with nothing else → a pile of errors.
    unset($post['smartserve_cert_id'], $post['smartserve_issued'], $post['smartserve_expiry']);
    unset($files['smartserve_document']);
    $post['other_1_provider'] = 'Somewhere';
    $post['permit_has'] = 'yes';
}
if ($scenario === 'nocerts') {
    // Holds nothing, no permit — a valid "nothing to report" update.
    $post['smartserve_has'] = 'no';
    unset($post['smartserve_cert_id'], $post['smartserve_issued'], $post['smartserve_expiry']);
    $files = [];
}
if ($scenario === 'badpdf') {
    // A corrupt uploaded PDF must break the PDF merge and trigger the
    // encrypted-ZIP fallback (never a failed submission).
    $files['smartserve_document'] = ['name' => 'ss.pdf', 'type' => 'application/pdf', 'tmp_name' => "$tmp/broken.pdf", 'error' => 0, 'size' => filesize("$tmp/broken.pdf")];
}
if ($scenario === 'sigfile') {
    unset($post['signature']);
    $files['signature_file'] = ['name' => 'signature.png', 'type' => 'image/png', 'tmp_name' => "$tmp/sig.png", 'error' => 0, 'size' => filesize("$tmp/sig.png")];
}

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['CONTENT_LENGTH'] = '10000';
$_POST = $post;
$_FILES = $files;

fwrite(STDERR, "Scenario: {$scenario}\n");
require $root . '/public/certs-submit.php';
