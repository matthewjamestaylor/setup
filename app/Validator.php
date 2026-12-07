<?php

declare(strict_types=1);

namespace Legends;

/**
 * Authoritative server-side validation for the NEW-HIRE onboarding form.
 *
 * Consumes raw $_POST / $_FILES, returns a structured result:
 *   [
 *     'ok'        => bool,
 *     'errors'    => [ fieldKey => message, ... ],
 *     'data'      => [ fieldKey => cleanScalar, ... ],
 *     'files'     => [ PreparedFile, ... ],   // processed uploads (in workDir)
 *     'signature' => ?string,                 // path to signature PNG in workDir
 *   ]
 *
 * A PreparedFile is:
 *   ['field'=>..,'label'=>..,'kind'=>'doc|image','path'=>..,'ext'=>..,'mime'=>..,'size'=>int]
 *
 * The generic machinery (scalar rules, upload processing, signature) lives
 * in BaseValidator; this class holds the onboarding field map wiring and
 * its cross-field rules.
 */
final class Validator extends BaseValidator
{
    public function validate(array $post, array $filesInput): array
    {
        $this->validateScalars($post, FieldMap::fields());
        $this->applyConditionalRules($post);
        $this->processUploads($filesInput, FieldMap::FILES);
        $this->processSignature($post, $filesInput);

        return $this->result();
    }

    // ------------------------------------------------------------------ //
    // Conditional (cross-field) requirements
    // ------------------------------------------------------------------ //
    private function applyConditionalRules(array $post): void
    {
        $today = new \DateTimeImmutable('today');

        // --- Pronouns: "other" requires the specify field -----------------
        if (($this->data['pronouns'] ?? '') === 'other') {
            if (($this->data['pronouns_other'] ?? '') === '') {
                $this->fail('pronouns_other', 'Please specify your pronouns.');
            }
        } else {
            $this->data['pronouns_other'] = '';
        }

        // --- Yes/No detail gates ------------------------------------------
        foreach ([
            ['trips_has', 'trips_details', 'Please describe your upcoming trips or time off.'],
            ['allergies_has', 'allergies_details', 'Please describe your allergies.'],
            ['medical_has', 'medical_details', 'Please describe your medical conditions.'],
        ] as [$has, $details, $msg]) {
            if (($this->data[$has] ?? '') === 'yes') {
                if (($this->data[$details] ?? '') === '') {
                    $this->fail($details, $msg);
                }
            } else {
                $this->data[$details] = '';
            }
        }

        // --- SIN beginning with 9 → permit block; IRCC only if expired -----
        $sin = $this->data['sin'] ?? '';
        $isNine = $sin !== '' && ($sin[0] ?? '') === '9';
        if ($isNine) {
            foreach (['sin_issued', 'sin_expiry', 'permit_type', 'permit_number', 'permit_issued', 'permit_expiry'] as $k) {
                if (($this->data[$k] ?? '') === '') {
                    $this->fail($k, FieldMap::label($k) . ' is required because your SIN begins with 9.');
                }
            }
            $exp = Support::parseDate($this->data['permit_expiry'] ?? '');
            $permitExpired = $exp !== null && $exp < $today;
            if ($permitExpired) {
                if (($this->data['ircc_letter_id'] ?? '') === '') {
                    $this->fail('ircc_letter_id', 'IRCC Letter ID is required because your permit is expired.');
                }
            } else {
                $this->data['ircc_letter_id'] = '';
            }
        } else {
            foreach (['sin_issued', 'sin_expiry', 'permit_type', 'permit_number', 'permit_issued', 'permit_expiry', 'ircc_letter_id'] as $k) {
                $this->data[$k] = '';
            }
        }

        // --- Government ID expiry required if the selected type renews ------
        $idType = $this->data['gov_doc_type'] ?? '';
        $renews = FieldMap::ID_TYPES[$idType]['renews'] ?? false;
        if ($renews) {
            $exp = Support::parseDate($this->data['gov_expiry_date'] ?? '');
            if (($this->data['gov_expiry_date'] ?? '') === '') {
                $this->fail('gov_expiry_date', 'Expiry Date is required for this ID type.');
            } elseif ($exp !== null && $exp < $today) {
                $this->fail('gov_expiry_date', 'This ID appears to be expired — please provide current, valid identification.');
            }
        } else {
            $this->data['gov_expiry_date'] = '';
        }

        // --- Direct deposit: bank/institution + confirm-account match ------
        $bank = $this->data['dd_bank'] ?? '';
        if ($bank === 'other') {
            if (($this->data['dd_bank_other'] ?? '') === '') {
                $this->fail('dd_bank_other', 'Please enter the name of your financial institution.');
            }
        } else {
            $this->data['dd_bank_other'] = '';
            $inst = FieldMap::BANKS[$bank]['institution'] ?? null;
            if ($inst !== null) {
                // Authoritative: set the canonical institution number server-side.
                $this->data['dd_institution_number'] = $inst;
                unset($this->errors['dd_institution_number']);
            }
        }
        if (($this->data['dd_account_number'] ?? '') !== '' && ($this->data['dd_account_confirm'] ?? '') !== ''
            && $this->data['dd_account_number'] !== $this->data['dd_account_confirm']) {
            $this->fail('dd_account_confirm', 'The account numbers do not match — please re-enter.');
        }

        // --- Availability: enabled day requires start<end; ≥1 day required --
        $anyDay = false;
        foreach (FieldMap::DAYS as $day => $label) {
            $on = ($this->data["avail_{$day}_enabled"] ?? '') === '1';
            if (!$on) {
                $this->data["avail_{$day}_start"] = '';
                $this->data["avail_{$day}_end"]   = '';
                continue;
            }
            $anyDay = true;
            $s = $this->data["avail_{$day}_start"] ?? '';
            $e = $this->data["avail_{$day}_end"] ?? '';
            if ($s === '' || $e === '') {
                $this->fail("avail_{$day}_start", "Enter a start and end time for {$label}, or unmark it.");
                continue;
            }
            $sm = Support::parseTime($s);
            $em = Support::parseTime($e);
            if ($sm !== null && $em !== null && $em <= $sm) {
                $this->fail("avail_{$day}_end", "{$label} end time must be after the start time.");
            }
        }
        if (!$anyDay) {
            $this->fail('availability', 'Please select at least one day of availability.');
        }

        // --- Certifications: Yes → require details+doc; age-gate Smart Serve -
        $age = $this->ageFromDob($this->data['date_of_birth'] ?? '');
        foreach (FieldMap::CERTS as $key => $meta) {
            if (!empty($meta['age_gated']) && $age !== null && $age < ($meta['min_age'] ?? 18)) {
                // Under the minimum age: skip this certification entirely.
                $this->data["{$key}_has"] = 'na';
                foreach ($this->certGroupKeys($key, $meta) as $k) {
                    $this->data[$k] = '';
                }
                continue;
            }
            if (($this->data["{$key}_has"] ?? '') === 'yes') {
                $req = ["{$key}_first_name", "{$key}_last_name", "{$key}_cert_id", "{$key}_issued", "{$key}_expiry"];
                if (!empty($meta['provider'])) {
                    $req[] = "{$key}_provider";
                }
                foreach ($req as $k) {
                    if (($this->data[$k] ?? '') === '') {
                        $this->fail($k, FieldMap::label($k) . ' is required.');
                    }
                }
            } else {
                foreach ($this->certGroupKeys($key, $meta) as $k) {
                    $this->data[$k] = '';
                }
            }
        }

        // --- Emergency contacts (repeatable) ------------------------------
        $this->validateContacts($post);
    }

    // ------------------------------------------------------------------ //
    // Emergency contacts (repeatable array: $post['contacts'][i][field])
    // ------------------------------------------------------------------ //
    private function validateContacts(array $post): void
    {
        $contacts = $post['contacts'] ?? [];
        if (!is_array($contacts)) {
            $contacts = [];
        }

        $ownPhones = array_filter([
            Support::phoneDigits($this->data['mobile_phone'] ?? ''),
            Support::phoneDigits($this->data['home_phone'] ?? ''),
            Support::phoneDigits($this->data['other_phone'] ?? ''),
        ]);
        $ownEmails = array_filter([
            mb_strtolower($this->data['primary_email'] ?? ''),
            mb_strtolower($this->data['secondary_email'] ?? ''),
        ]);

        $tmpl  = FieldMap::contactFields();
        $clean = [];
        $index = 0;

        foreach ($contacts as $c) {
            if (!is_array($c) || $index >= FieldMap::MAX_CONTACTS) {
                continue;
            }
            $isPrimary = $index === 0;

            $row = [];
            $anyData = false;
            foreach ($tmpl as $fk => $spec) {
                $raw = Support::oneLine(Support::clean((string) ($c[$fk] ?? ''), 200));
                [$cv, $err] = $this->checkValue($spec['rule'], $raw, $spec);
                if ($err !== null) {
                    $this->fail("contacts.{$index}.{$fk}", $spec['label'] . ' ' . $err . '.');
                }
                $row[$fk] = $cv;
                if ($cv !== '') {
                    $anyData = true;
                }
            }

            // A blank added row (not primary) is simply dropped.
            if (!$isPrimary && !$anyData) {
                continue;
            }

            $reqKeys = ['first_name', 'last_name', 'relationship', 'phone', 'phone_device', 'phone_location'];
            if ($isPrimary) {
                $reqKeys[] = 'email';
                $reqKeys[] = 'email_location';
            }
            foreach ($reqKeys as $rk) {
                if (($row[$rk] ?? '') === '') {
                    $this->fail("contacts.{$index}.{$rk}", $tmpl[$rk]['label'] . ' is required' . ($isPrimary ? ' for the primary contact' : '') . '.');
                }
            }
            if (($row['relationship'] ?? '') === 'other' && ($row['relationship_other'] ?? '') === '') {
                $this->fail("contacts.{$index}.relationship_other", 'Please specify the relationship.');
            }
            if (($row['email'] ?? '') !== '' && ($row['email_location'] ?? '') === '') {
                $this->fail("contacts.{$index}.email_location", 'Please choose Home or Work for the email.');
            }

            // Must not be the employee's own contact info.
            $cp = Support::phoneDigits($row['phone'] ?? '');
            if ($cp !== '' && in_array($cp, $ownPhones, true)) {
                $this->fail("contacts.{$index}.phone", "This matches your own phone number — please provide someone else's.");
            }
            $ce = mb_strtolower($row['email'] ?? '');
            if ($ce !== '' && in_array($ce, $ownEmails, true)) {
                $this->fail("contacts.{$index}.email", "This matches your own email — please provide someone else's.");
            }

            $clean[$index] = $row;
            $index++;
        }

        if ($index === 0) {
            $this->fail('contacts.0.first_name', 'At least one emergency contact is required.');
        }
        $this->data['contacts'] = $clean;
    }

    private function ageFromDob(string $dob): ?int
    {
        $dt = Support::parseDate($dob);
        return $dt ? (int) $dt->diff(new \DateTimeImmutable('today'))->y : null;
    }

    private function certGroupKeys(string $key, array $meta): array
    {
        $keys = ["{$key}_first_name", "{$key}_middle_name", "{$key}_last_name", "{$key}_cert_id", "{$key}_issued", "{$key}_expiry"];
        if (!empty($meta['provider'])) {
            $keys[] = "{$key}_provider";
        }
        return $keys;
    }

    /** Effective (conditional) requiredness for a file field. */
    protected function isFileRequired(string $field, array $meta): bool
    {
        $sin = $this->data['sin'] ?? '';
        $isNine = $sin !== '' && ($sin[0] ?? '') === '9';
        if ($field === 'permit_document') {
            return $isNine;
        }
        if ($field === 'ircc_document') {
            if (!$isNine) {
                return false;
            }
            $exp = Support::parseDate($this->data['permit_expiry'] ?? '');
            return $exp !== null && $exp < new \DateTimeImmutable('today');
        }
        foreach (FieldMap::CERTS as $ck => $_cm) {
            if ($field === "{$ck}_document") {
                return ($this->data["{$ck}_has"] ?? '') === 'yes';
            }
        }
        return (bool) $meta['required'];
    }
}
