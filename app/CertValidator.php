<?php

declare(strict_types=1);

namespace Legends;

/**
 * Authoritative server-side validation for the STAFF CERTIFICATION UPDATE
 * form (public/certs.php). Returns the same result shape as Validator.
 *
 * Rules:
 *   - Smart Serve / Food Safety: yes/no answer required; "yes" requires
 *     certificate ID, issued + expiry dates (provider for Food Safety),
 *     and the certificate upload.
 *   - Other certifications (up to CertFieldMap::MAX_OTHER rows): a row with
 *     ANY data (or an upload) requires at least the name, issued date and
 *     the document; expiry/ID/provider stay optional (not every certificate
 *     expires or carries a number).
 *   - Work/study permit: "yes" requires type, number, issued/expiry dates
 *     and the permit upload; an EXPIRED permit additionally requires the
 *     IRCC letter ID + letter upload (proof of maintained status).
 */
final class CertValidator extends BaseValidator
{
    public function validate(array $post, array $filesInput): array
    {
        $this->validateScalars($post, CertFieldMap::fields());
        $this->applyConditionalRules($filesInput);
        $this->processUploads($filesInput, CertFieldMap::files());
        $this->assignDocCodes();
        $this->processSignature($post, $filesInput);

        return $this->result();
    }

    // ------------------------------------------------------------------ //
    // Conditional (cross-field) requirements
    // ------------------------------------------------------------------ //
    private function applyConditionalRules(array $filesInput): void
    {
        $today = new \DateTimeImmutable('today');

        // --- Named certifications: Yes → require the details ---------------
        foreach (CertFieldMap::CERTS as $key => $meta) {
            if (($this->data["{$key}_has"] ?? '') === 'yes') {
                $req = ["{$key}_cert_id", "{$key}_issued", "{$key}_expiry"];
                if (!empty($meta['provider'])) {
                    $req[] = "{$key}_provider";
                }
                foreach ($req as $k) {
                    if (($this->data[$k] ?? '') === '') {
                        $this->fail($k, CertFieldMap::label($k) . ' is required.');
                    }
                }
            } else {
                foreach (["{$key}_cert_id", "{$key}_issued", "{$key}_expiry", "{$key}_provider"] as $k) {
                    if (array_key_exists($k, $this->data)) {
                        $this->data[$k] = '';
                    }
                }
            }
        }

        // --- Other certifications: any data in a row → name+issued+doc -----
        for ($i = 1; $i <= CertFieldMap::MAX_OTHER; $i++) {
            $keys = ["other_{$i}_name", "other_{$i}_provider", "other_{$i}_cert_id", "other_{$i}_issued", "other_{$i}_expiry"];
            $hasScalar = false;
            foreach ($keys as $k) {
                if (($this->data[$k] ?? '') !== '') {
                    $hasScalar = true;
                }
            }
            $up = $filesInput["other_{$i}_document"] ?? null;
            $hasDoc = is_array($up) && (int) ($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

            if (!$hasScalar && !$hasDoc) {
                continue; // untouched row
            }
            if (($this->data["other_{$i}_name"] ?? '') === '') {
                $this->fail("other_{$i}_name", 'Please enter the name of this certification.');
            }
            if (($this->data["other_{$i}_issued"] ?? '') === '') {
                $this->fail("other_{$i}_issued", 'Please enter the date this certification was issued.');
            }
        }

        // --- Work / study permit -------------------------------------------
        if (($this->data['permit_has'] ?? '') === 'yes') {
            foreach (['permit_type', 'permit_number', 'permit_issued', 'permit_expiry'] as $k) {
                if (($this->data[$k] ?? '') === '') {
                    $this->fail($k, CertFieldMap::label($k) . ' is required.');
                }
            }
            $exp = Support::parseDate($this->data['permit_expiry'] ?? '');
            if ($exp !== null && $exp < $today) {
                if (($this->data['ircc_letter_id'] ?? '') === '') {
                    $this->fail('ircc_letter_id', 'IRCC Letter ID is required because your permit is expired.');
                }
            } else {
                $this->data['ircc_letter_id'] = '';
            }
        } else {
            foreach (['permit_type', 'permit_number', 'permit_issued', 'permit_expiry', 'ircc_letter_id'] as $k) {
                $this->data[$k] = '';
            }
        }
    }

    /** Effective (conditional) requiredness for a file field. */
    protected function isFileRequired(string $field, array $meta): bool
    {
        foreach (CertFieldMap::CERTS as $ck => $_cm) {
            if ($field === "{$ck}_document") {
                return ($this->data["{$ck}_has"] ?? '') === 'yes';
            }
        }
        if ($field === 'permit_document') {
            return ($this->data['permit_has'] ?? '') === 'yes';
        }
        if ($field === 'ircc_document') {
            if (($this->data['permit_has'] ?? '') !== 'yes') {
                return false;
            }
            $exp = Support::parseDate($this->data['permit_expiry'] ?? '');
            return $exp !== null && $exp < new \DateTimeImmutable('today');
        }
        if (preg_match('/^other_(\d+)_document$/', $field, $m)) {
            return ($this->data["other_{$m[1]}_name"] ?? '') !== '';
        }
        return (bool) ($meta['required'] ?? false);
    }

    /**
     * Stamp each prepared file with its HR filing code (used in the package
     * filenames / page captions): SS, FS, WP/SP by permit type, EP for the
     * IRCC letter, C1..C6 for other certifications.
     */
    private function assignDocCodes(): void
    {
        foreach ($this->files as $field => &$f) {
            foreach (CertFieldMap::CERTS as $ck => $cm) {
                if ($field === "{$ck}_document") {
                    $f['code'] = $cm['code'];
                    continue 2;
                }
            }
            if ($field === 'permit_document') {
                $f['code'] = (($this->data['permit_type'] ?? '') === 'study') ? 'SP' : 'WP';
            } elseif ($field === 'ircc_document') {
                $f['code'] = 'EP';
            } elseif (preg_match('/^other_(\d+)_document$/', $field, $m)) {
                $f['code'] = 'C' . $m[1];
                // Use the certification's own name as the document label.
                $name = (string) ($this->data["other_{$m[1]}_name"] ?? '');
                if ($name !== '') {
                    $f['label'] = $name;
                }
            }
        }
        unset($f);
    }
}
