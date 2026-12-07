<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use Legends\CertFieldMap;
use Legends\Turnstile;
use Legends\Support;

$turnstile = new Turnstile((array) cfg('turnstile', []));
$tsEnabled = $turnstile->enabled();
$siteKey   = (string) cfg('turnstile.site_key', '');
$formToken = Support::makeFormToken(time());
$honeypot  = (string) cfg('security.honeypot_field', 'hp_check_field');
$testMode  = Support::testMode($_GET['test'] ?? null);
$testToken = Support::testToken();
$today     = date('Y-m-d');
$e = fn($s) => Support::e((string) $s);

// Shared field helpers (field/selectField/yesnoField/textareaField/fileField).
require APP_PATH . '/form_ui.php';

/** Named certification section (yes/no gate → details + upload). */
function certSectionC(string $key, array $meta): void
{
    echo '<fieldset class="cert" data-cert="' . $key . '">';
    echo '<legend>' . htmlspecialchars($meta['label'], ENT_QUOTES) . '</legend>';
    echo '<div class="field col-3 yesno"><span class="ynlabel">Do you hold this certification? <span class="req">*</span></span><div class="ynrow">';
    echo '<label class="ynopt"><input type="radio" name="' . $key . '_has" value="yes" data-required="1" data-cert-has="' . $key . '"> <span>Yes</span></label>';
    echo '<label class="ynopt"><input type="radio" name="' . $key . '_has" value="no" data-required="1" data-cert-has="' . $key . '"> <span>No</span></label>';
    echo '</div><p class="err" id="f_' . $key . '_has-err" role="alert"></p></div>';
    echo '<div class="cert-body" hidden><div class="grid">';
    field("{$key}_cert_id", 'Certificate ID Number', ['col' => 1]);
    field("{$key}_issued", 'Issued Date', ['type' => 'date', 'col' => 1, 'validate' => 'date']);
    field("{$key}_expiry", 'Expiry Date', ['type' => 'date', 'col' => 1, 'validate' => 'date']);
    if (!empty($meta['provider'])) {
        field("{$key}_provider", 'Training Provider', ['col' => 3]);
    }
    fileField("{$key}_document", 'Upload certificate (PDF preferred)', ['help' => 'A digital PDF from your certification account is best.']);
    echo '</div></div></fieldset>';
}

/** One repeatable "other certification" block. Names are set by JS on reindex. */
function otherCertBlock(): void
{
    echo '<fieldset class="cert ocert" data-ocert>';
    echo '<legend>Other Certification <button type="button" class="btn-link remove-ocert">Remove</button></legend>';
    echo '<div class="grid">';
    echo '<div class="field col-2"><label>Certification / Training Name <span class="req">*</span></label><input type="text" maxlength="80" data-of="name"><p class="err" data-err="name" role="alert"></p></div>';
    echo '<div class="field col-1"><label>Training Provider</label><input type="text" maxlength="80" data-of="provider"><p class="err" data-err="provider" role="alert"></p></div>';
    echo '<div class="field col-1"><label>Certificate ID Number</label><input type="text" maxlength="60" data-of="cert_id"><p class="err" data-err="cert_id" role="alert"></p></div>';
    echo '<div class="field col-1"><label>Issued Date <span class="req">*</span></label><input type="date" data-validate="date" data-of="issued"><p class="err" data-err="issued" role="alert"></p></div>';
    echo '<div class="field col-1"><label>Expiry Date</label><input type="date" data-validate="date" data-of="expiry"><p class="err" data-err="expiry" role="alert"></p></div>';
    echo '<div class="field col-3 filefield"><label>Upload certificate (PDF preferred) <span class="req">*</span></label><input type="file" accept=".pdf,.png,.jpg,.jpeg" data-of="document"><p class="filename" data-filename></p><p class="err" data-err="document" role="alert"></p></div>';
    echo '</div></fieldset>';
}

$steps = ['Welcome', 'Your Details', 'Certifications', 'Work / Study Permit', 'Review & Sign'];
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title>Certification Update · Legends Global</title>
<link rel="preconnect" href="https://challenges.cloudflare.com">
<link rel="stylesheet" href="assets/css/app.css?v=10">
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><circle cx='16' cy='16' r='13' fill='none' stroke='%23111' stroke-width='5'/></svg>">
<?php if ($tsEnabled): ?>
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
<?php endif; ?>
</head>
<body data-turnstile="<?= $tsEnabled ? '1' : '0' ?>"
      data-test="<?= $testMode ? '1' : '0' ?>"
      data-steps='<?= htmlspecialchars(json_encode($steps, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>'
      data-maxother="<?= (int) CertFieldMap::MAX_OTHER ?>"
      data-today="<?= $e($today) ?>">

<?php if ($testMode): ?>
<div class="testbar">⚡ TEST MODE — submissions are marked <strong>[TEST]</strong> and routed to the test inbox. <button type="button" id="fillTest" class="btn-test">Fill test data</button></div>
<?php endif; ?>

<header class="topbar">
  <div class="brand">
    <svg class="logo" viewBox="0 0 40 40" aria-hidden="true"><circle cx="20" cy="20" r="14" fill="none" stroke="currentColor" stroke-width="6"/><circle cx="30" cy="10" r="3" fill="currentColor"/></svg>
    <span class="brand-name"><strong>LEGENDS</strong><em>GLOBAL</em></span>
  </div>
  <div class="brand-title">CERTIFICATION UPDATE</div>
</header>

<div class="progress-wrap" aria-hidden="true">
  <div class="progress"><div class="progress-bar" id="progressBar"></div></div>
  <div class="progress-label"><span id="stepName">Welcome</span><span id="stepCount">Step 1 of <?= count($steps) ?></span></div>
</div>

<main class="wrap">
<form id="certs-form" novalidate autocomplete="on" enctype="multipart/form-data" action="certs-submit.php" method="post">
  <input type="hidden" name="form_token" value="<?= $e($formToken) ?>">
  <?php if ($testMode): ?><input type="hidden" name="test_token" value="<?= $e($testToken) ?>"><?php endif; ?>
  <!-- Honeypot: hidden bot trap. `readonly` is critical — browser autofill
       never writes into readonly fields, so real users can't trip it, while
       naive bots setting every input still do. -->
  <div class="hp" aria-hidden="true"><label>Leave this field empty<input type="text" name="<?= $e($honeypot) ?>" tabindex="-1" autocomplete="off" readonly></label></div>

  <!-- STEP 1: WELCOME -->
  <section class="step" data-step="0" aria-label="Welcome">
    <h1>Certification &amp; Training Update</h1>
    <p class="lead">Help us keep your employee record up to date. Use this secure form to submit your <strong>Smart Serve</strong>, <strong>Food Safety</strong>, and any other certifications or training you have completed — and, if you work in Canada on a <strong>work or study permit</strong>, your current permit details.</p>
    <div class="notice"><h3>Your information is protected</h3><p>Nothing you enter is stored on this website. On submit, your details and documents are packaged into a single <strong>encrypted file</strong> and emailed directly to Human Resources, then discarded from this server.</p></div>
    <div class="privacy-box"><h3>Privacy Notice, Purpose of Collection, and Consent</h3><p>The personal information collected on this form is required for employment administration purposes, including workplace safety, regulatory compliance, scheduling, and the maintenance of accurate certification and work-authorization records. Information is collected under the authority of applicable Ontario legislation, including the <em>Employment Standards Act, 2000</em> and the <em>Occupational Health and Safety Act</em>, and is handled per applicable privacy legislation. Access is limited to authorized personnel. To ask questions or request access/correction, contact Human Resources.</p></div>
    <label class="check big" for="f_privacy_ack"><input type="checkbox" id="f_privacy_ack" name="privacy_ack" value="1" data-required="1"> <span>I acknowledge that I have read and understand this Privacy Notice and consent to the collection, use, and storage of my personal information for the purposes described above. <span class="req">*</span></span></label>
    <p class="err" id="f_privacy_ack-err" role="alert"></p>
  </section>

  <!-- STEP 2: YOUR DETAILS -->
  <section class="step" data-step="1" hidden aria-label="Your details">
    <h2>Your Details</h2>
    <p class="lead">So we can match this update to your employee record.</p>
    <div class="grid">
      <?php
      field('first_name', 'First Name (Legal)', ['required' => true, 'autocomplete' => 'given-name', 'col' => 1, 'validate' => 'name']);
      field('middle_name', 'Middle Name (Legal)', ['autocomplete' => 'additional-name', 'col' => 1, 'validate' => 'name']);
      field('last_name', 'Last Name (Legal)', ['required' => true, 'autocomplete' => 'family-name', 'col' => 1, 'validate' => 'name']);
      field('primary_email', 'Email Address', ['type' => 'email', 'required' => true, 'autocomplete' => 'email', 'col' => 2, 'validate' => 'email']);
      field('mobile_phone', 'Mobile Phone', ['type' => 'tel', 'required' => true, 'autocomplete' => 'mobile tel', 'col' => 1, 'validate' => 'tel', 'phone' => true, 'placeholder' => '+1 (416) 555-0142']);
      field('position', 'Position / Role', ['col' => 3, 'help' => 'Optional — e.g. Server, Bartender, Supervisor.']);
      ?>
    </div>
  </section>

  <!-- STEP 3: CERTIFICATIONS -->
  <section class="step" data-step="2" hidden aria-label="Certifications">
    <h2>Certifications</h2>
    <p class="lead">Tell us which certifications you hold. If you hold one, its details and a copy are required.</p>
    <?php foreach (CertFieldMap::CERTS as $key => $meta) {
        certSectionC($key, $meta);
    } ?>
    <h3 class="subhead">Other Certifications &amp; Training</h3>
    <p class="lead">Add any other certifications or completed training from external providers (e.g. First Aid/CPR, WHMIS, AGCO, culinary or hospitality training).</p>
    <div id="ocerts"></div>
    <button type="button" class="btn-ghost" id="addOcert">+ Add a certification</button>
    <p class="err" id="ocerts-err" role="alert"></p>
  </section>

  <!-- STEP 4: WORK / STUDY PERMIT -->
  <section class="step" data-step="3" hidden aria-label="Work or study permit">
    <h2>Work / Study Permit</h2>
    <p class="lead">So we can make sure our work-authorization records are up to date.</p>
    <div class="grid">
      <?php yesnoField('permit_has', 'Are you working in Canada on a work or study permit?'); ?>
    </div>
    <div id="permit-block" class="conditional" hidden>
      <div class="cond-note">Please provide your current permit details and upload a copy.</div>
      <div class="grid">
        <?php
        selectField('permit_type', 'Permit Type', CertFieldMap::PERMIT_TYPES, ['col' => 1]);
        field('permit_number', 'Permit Number', ['col' => 1]);
        field('permit_issued', 'Permit Issued Date', ['type' => 'date', 'col' => 1, 'validate' => 'date']);
        field('permit_expiry', 'Permit Expiry Date', ['type' => 'date', 'col' => 1, 'validate' => 'date', 'extra' => 'data-permit-expiry']);
        fileField('permit_document', 'Upload your permit', []);
        ?>
      </div>
      <div id="ircc-block" class="conditional" hidden>
        <div class="cond-note">Your permit appears to be <strong>expired</strong> — please provide your IRCC letter (proof of maintained/implied status).</div>
        <div class="grid">
          <?php
          field('ircc_letter_id', 'IRCC Letter ID', ['col' => 1]);
          fileField('ircc_document', 'Upload your IRCC letter', []);
          ?>
        </div>
      </div>
    </div>
  </section>

  <!-- STEP 5: REVIEW & SIGN -->
  <section class="step" data-step="4" hidden aria-label="Review and sign">
    <h2>Review &amp; Sign</h2>
    <div class="review" id="reviewSummary" aria-live="polite"></div>
    <div class="privacy-box"><p>I certify that all information provided is true, complete, and accurate to the best of my knowledge, and that the documents I have uploaded are genuine and unaltered. I understand it is my responsibility to promptly notify Human Resources of any changes to my certifications or work-authorization documents.</p></div>
    <label class="check" for="f_declaration_ack"><input type="checkbox" id="f_declaration_ack" name="declaration_ack" value="1" data-required="1"> <span>I certify the above declaration is true and accurate. <span class="req">*</span></span></label>
    <p class="err" id="f_declaration_ack-err" role="alert"></p>
    <div class="grid">
      <?php
      field('employee_name', 'Your Full Legal Name (typed)', ['required' => true, 'col' => 2, 'validate' => 'name']);
      field('signature_date', 'Date', ['type' => 'date', 'required' => true, 'value' => $today, 'readonly' => true, 'col' => 1]);
      ?>
    </div>
    <div class="field col-3 sigfield">
      <label>Signature <span class="req">*</span></label>
      <div class="sigpad-wrap"><canvas id="signaturePad" class="sigpad" width="600" height="180" role="img" tabindex="0" aria-label="Signature drawing area" aria-describedby="f_signature-err"></canvas><button type="button" class="btn-ghost sig-clear" id="sigClear">Clear</button></div>
      <p class="help">Sign above using your mouse or finger.</p>
      <input type="hidden" name="signature" id="signatureInput">
      <p class="err" id="f_signature-err" role="alert"></p>
    </div>
    <?php if ($tsEnabled): ?>
    <div class="turnstile-wrap"><div class="cf-turnstile" data-sitekey="<?= $e($siteKey) ?>" data-theme="light"></div><p class="err" id="turnstile-err" role="alert"></p></div>
    <?php endif; ?>
    <div class="submit-note">By submitting, your information is encrypted and emailed securely to Human Resources. Nothing is stored on this website.</div>
  </section>

  <div class="nav">
    <button type="button" class="btn-ghost" id="btnBack" hidden>Back</button>
    <div class="nav-spacer"></div>
    <button type="button" class="btn" id="btnNext">Continue</button>
    <button type="submit" class="btn btn-primary" id="btnSubmit" hidden>Submit securely</button>
  </div>
</form>

<template id="ocert-template"><?php otherCertBlock(); ?></template>

<div class="overlay" id="successOverlay" hidden><div class="success-card"><div class="success-icon">✓</div><h2>Submission received</h2><p>Thank you. Your certifications have been encrypted and sent securely to Human Resources.</p><p class="ref">Reference: <strong id="successRef"></strong></p><p class="muted notewarn" id="successNote" hidden></p><p class="muted">You may now close this window.</p></div></div>
<div class="overlay" id="sendingOverlay" hidden><div class="success-card"><div class="spinner"></div><h2>Encrypting &amp; sending…</h2><p class="muted">This can take a moment while your documents are packaged securely.</p></div></div>
</main>

<footer class="foot"><span>Legends Global · Confidential</span><span>Need help? Contact Human Resources.</span></footer>
<script src="assets/js/certs.js?v=1" defer></script>
</body>
</html>
