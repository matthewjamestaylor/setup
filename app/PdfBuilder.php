<?php

declare(strict_types=1);

namespace Legends;

/**
 * Builds the branded "Employee Information" summary PDF that mirrors the
 * Legends Global paper form. The shared page furniture and layout helpers
 * live in BasePdf; this class lays out the onboarding submission.
 *
 * Usage:
 *   $path = (new PdfBuilder($data, $files, $signaturePath, $meta))->render($workDir);
 */
final class PdfBuilder extends BasePdf
{
    /** Pastel day colours, matching the paper form. */
    private const DAY_COLORS = [
        'monday'    => [248, 203, 203],
        'tuesday'   => [230, 204, 240],
        'wednesday' => [204, 224, 245],
        'thursday'  => [204, 240, 240],
        'friday'    => [204, 240, 204],
        'saturday'  => [245, 240, 204],
        'sunday'    => [248, 221, 188],
    ];

    public function __construct(array $data, array $files, ?string $signaturePath, array $meta)
    {
        parent::__construct($data, $files, $signaturePath, $meta);
        $this->SetTitle('Legends Global – Employee Information');
        $this->SetCreator('Legends Global Onboarding');
    }

    protected function docTitle(): string
    {
        return 'EMPLOYEE INFORMATION';
    }

    protected function docSubLine(): string
    {
        return 'CONFIDENTIAL – New Hire Submission';
    }

    public function render(string $workDir): string
    {
        $this->AddPage();

        $this->sectionBar('PERSONAL INFORMATION');
        $this->row([
            ['label' => 'First Name (Legal)', 'value' => $this->disp('first_name')],
            ['label' => 'Middle Name (Legal)', 'value' => $this->disp('middle_name')],
            ['label' => 'Last Name (Legal)', 'value' => $this->disp('last_name')],
        ]);
        $this->row([
            ['label' => 'Preferred Name', 'value' => $this->disp('preferred_name')],
            ['label' => 'Pronouns', 'value' => $this->dispPronouns()],
            ['label' => 'Date of Birth', 'value' => $this->disp('date_of_birth')],
        ]);
        $this->row([
            ['label' => 'Home Street Address', 'value' => $this->disp('street_address'), 'w' => 2],
            ['label' => 'Unit / Apt', 'value' => $this->disp('unit'), 'w' => 1],
        ]);
        $this->row([
            ['label' => 'City', 'value' => $this->disp('city')],
            ['label' => 'Province', 'value' => $this->disp('province')],
            ['label' => 'Postal Code', 'value' => $this->disp('postal_code')],
        ]);
        $this->row([
            ['label' => 'Mobile Phone', 'value' => $this->disp('mobile_phone')],
            ['label' => 'Home Phone', 'value' => $this->disp('home_phone')],
            ['label' => 'Other Phone', 'value' => $this->disp('other_phone')],
        ]);
        $this->row([
            ['label' => 'Primary Email', 'value' => $this->disp('primary_email')],
            ['label' => 'Secondary Email', 'value' => $this->disp('secondary_email')],
        ]);

        // Emergency contacts (repeatable)
        $this->sectionBar('EMERGENCY CONTACTS');
        $contacts = is_array($this->data['contacts'] ?? null) ? $this->data['contacts'] : [];
        if ($contacts === []) {
            $this->paragraph('No emergency contact provided.');
        }
        foreach ($contacts as $i => $c) {
            $this->subLabel(($i === 0 ? 'Primary Contact' : 'Additional Contact') . ' #' . ($i + 1));
            $name = trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''));
            $rel = FieldMap::RELATIONSHIPS[$c['relationship'] ?? ''] ?? '';
            if (($c['relationship'] ?? '') === 'other' && ($c['relationship_other'] ?? '') !== '') {
                $rel = $c['relationship_other'];
            }
            $this->row([
                ['label' => 'Name', 'value' => $name !== '' ? $name : '—'],
                ['label' => 'Relationship', 'value' => $rel !== '' ? $rel : '—'],
            ]);
            $phone = trim(($c['phone'] ?? '')
                . (($c['phone_device'] ?? '') ? ' (' . (FieldMap::PHONE_DEVICES[$c['phone_device']] ?? '') . ')' : '')
                . (($c['phone_location'] ?? '') ? ' · ' . (FieldMap::CONTACT_LOCATIONS[$c['phone_location']] ?? '') : ''));
            $email = trim(($c['email'] ?? '') . (($c['email_location'] ?? '') ? ' · ' . (FieldMap::CONTACT_LOCATIONS[$c['email_location']] ?? '') : ''));
            $this->row([
                ['label' => 'Phone', 'value' => $phone !== '' ? $phone : '—'],
                ['label' => 'Email', 'value' => $email !== '' ? $email : '—'],
            ]);
        }

        // Availability
        $this->sectionBar('GENERAL AVAILABILITY');
        $this->availabilityTable();
        $this->row([
            ['label' => 'Desired hours per week', 'value' => $this->disp('desired_hours')],
        ]);
        if ($this->disp('availability_comments') !== '—') {
            $this->block('Comments / Additional Information', $this->disp('availability_comments'));
        }
        $this->row([['label' => 'Upcoming trips / time off', 'value' => $this->yn('trips_has')]]);
        if (($this->data['trips_has'] ?? '') === 'yes') {
            $this->block('Trip / time-off details', $this->disp('trips_details'));
        }

        // Medical (yes/no + details)
        $this->sectionBar('MEDICAL AND SAFETY INFORMATION');
        $this->row([
            ['label' => 'Has allergies', 'value' => $this->yn('allergies_has')],
            ['label' => 'Has medical conditions', 'value' => $this->yn('medical_has')],
        ]);
        if (($this->data['allergies_has'] ?? '') === 'yes') {
            $this->block('Allergies', $this->disp('allergies_details'));
        }
        if (($this->data['medical_has'] ?? '') === 'yes') {
            $this->block('Medical Conditions', $this->disp('medical_details'));
        }

        // Work authorization
        $this->sectionBar('WORK AUTHORIZATION');
        $this->row([
            ['label' => 'Social Insurance Number', 'value' => $this->dispSin()],
            ['label' => 'SIN Issued Date', 'value' => $this->disp('sin_issued')],
            ['label' => 'SIN Expiry Date', 'value' => $this->disp('sin_expiry')],
        ]);
        if ((($this->data['sin'] ?? '')[0] ?? '') === '9') {
            $this->subLabel('Work / Study Permit (SIN begins with 9)');
            $this->row([
                ['label' => 'Permit Type', 'value' => FieldMap::PERMIT_TYPES[$this->data['permit_type'] ?? ''] ?? '—'],
                ['label' => 'Permit Number', 'value' => $this->disp('permit_number')],
            ]);
            $this->row([
                ['label' => 'Issued Date', 'value' => $this->disp('permit_issued')],
                ['label' => 'Expiry Date', 'value' => $this->disp('permit_expiry')],
            ]);
            if (($this->data['ircc_letter_id'] ?? '') !== '') {
                $this->row([['label' => 'IRCC Letter ID (permit expired)', 'value' => $this->disp('ircc_letter_id')]]);
            }
        }

        // Government ID
        $this->sectionBar('GOVERNMENT ISSUED IDENTIFICATION');
        $this->row([
            ['label' => 'First Name (Legal)', 'value' => $this->disp('gov_first_name')],
            ['label' => 'Middle Name (Legal)', 'value' => $this->disp('gov_middle_name')],
            ['label' => 'Last Name (Legal)', 'value' => $this->disp('gov_last_name')],
        ]);
        $this->row([
            ['label' => 'Document Type', 'value' => FieldMap::idTypeOptions()[$this->data['gov_doc_type'] ?? ''] ?? '—'],
            ['label' => 'Document ID Number', 'value' => $this->disp('gov_doc_number')],
            ['label' => 'Expiry Date', 'value' => $this->disp('gov_expiry_date')],
        ]);

        // Direct deposit
        $this->sectionBar('DIRECT DEPOSIT DETAILS');
        $this->row([
            ['label' => 'Financial Institution', 'value' => $this->dispBank()],
            ['label' => "Account Holder's Name", 'value' => $this->disp('dd_account_holder')],
        ]);
        $this->row([
            ['label' => 'Transit (5)', 'value' => $this->disp('dd_transit')],
            ['label' => 'Institution (3)', 'value' => $this->disp('dd_institution_number')],
            ['label' => 'Account Number', 'value' => $this->disp('dd_account_number')],
        ]);

        // Certifications — Yes/No per cert; details when held.
        $this->sectionBar('CERTIFICATIONS');
        foreach (FieldMap::CERTS as $key => $cmeta) {
            $has = $this->data["{$key}_has"] ?? '';
            if ($has === 'yes') {
                $this->subLabel($cmeta['label'] . ' — Yes');
                $cells = [
                    ['label' => 'Name', 'value' => $this->certName($key)],
                    ['label' => 'Certificate ID', 'value' => $this->disp("{$key}_cert_id")],
                    ['label' => 'Issued', 'value' => $this->disp("{$key}_issued")],
                    ['label' => 'Expiry', 'value' => $this->disp("{$key}_expiry")],
                ];
                $this->row($cells);
                if ($cmeta['provider']) {
                    $this->row([['label' => 'Training Provider', 'value' => $this->disp("{$key}_provider")]]);
                }
            } else {
                $label = $has === 'no' ? 'No' : ($has === 'na' ? 'Not applicable (under 18)' : '—');
                $this->row([['label' => $cmeta['label'], 'value' => $label]]);
            }
        }

        // Attachments summary
        $this->sectionBar('ATTACHED DOCUMENTS');
        $this->attachmentsList();

        // Headshot
        if (isset($this->files['headshot'])) {
            $this->sectionBar('HEADSHOT PHOTOGRAPH');
            $this->embedImage($this->files['headshot']['path'], 40);
        }

        // Declaration
        $this->sectionBar('DECLARATION & COMMUNICATION CONSENT');
        $this->paragraph(
            'The employee certified that all information provided is true, complete, and accurate to the best '
            . 'of their knowledge, and acknowledged responsibility to notify Human Resources of any changes to '
            . 'their personal, banking, work-authorization, contact, or certification information.'
        );
        $this->row([
            ['label' => 'Privacy Notice consent', 'value' => $this->yesNo('privacy_ack')],
            ['label' => 'Declaration acknowledged', 'value' => $this->yesNo('declaration_ack')],
            ['label' => 'Electronic comms consent', 'value' => $this->yesNo('comms_consent')],
        ]);
        $this->row([
            ['label' => 'Preferred Method of Contact', 'value' => $this->dispContact()],
            ['label' => 'Employee Name (typed)', 'value' => $this->disp('employee_name')],
            ['label' => 'Date Signed', 'value' => $this->disp('signature_date')],
        ]);
        $this->signatureBlock();

        $out = rtrim($workDir, '/') . '/employee-information.pdf';
        $this->Output('F', $out);
        return $out;
    }

    // ================================================================== //
    //  Onboarding-specific layout + value formatting
    // ================================================================== //
    private function availabilityTable(): void
    {
        $this->ensure(8);
        $rowH = 7.5;
        foreach (FieldMap::DAYS as $day => $label) {
            $this->ensure($rowH);
            $y = $this->GetY();
            $on = ($this->data["avail_{$day}_enabled"] ?? '') === '1';
            $start = $this->data["avail_{$day}_start"] ?? '';
            $end   = $this->data["avail_{$day}_end"] ?? '';

            // Day chip
            $this->SetFillColor(...self::DAY_COLORS[$day]);
            $this->SetDrawColor(...self::RULE);
            $this->Rect(14, $y, 40, $rowH - 1.5, 'DF');
            $this->SetXY(14, $y);
            $this->SetFont('Helvetica', 'B', 9);
            $this->SetTextColor(...self::INK);
            $this->Cell(40, $rowH - 1.5, ' ' . $label, 0, 0, 'L');

            // Availability text
            $this->SetXY(58, $y);
            $this->SetFont('Helvetica', '', 9.5);
            if ($on && $start !== '' && $end !== '') {
                $this->SetTextColor(...self::INK);
                $this->Cell(0, $rowH - 1.5, "{$start}  –  {$end}", 0, 0, 'L');
            } else {
                $this->SetTextColor(...self::GREY);
                $this->Cell(0, $rowH - 1.5, 'Not available', 0, 0, 'L');
            }
            $this->SetY($y + $rowH);
        }
        $this->SetTextColor(...self::INK);
        $this->Ln(1);
    }

    private function dispSin(): string
    {
        $d = (string) ($this->data['sin'] ?? '');
        if (strlen($d) === 9) {
            return substr($d, 0, 3) . '-' . substr($d, 3, 3) . '-' . substr($d, 6, 3);
        }
        return $d === '' ? '—' : $d;
    }

    private function dispContact(): string
    {
        $v = (string) ($this->data['preferred_contact'] ?? '');
        return FieldMap::CONTACT_METHODS[$v] ?? '—';
    }

    private function dispPronouns(): string
    {
        $v = (string) ($this->data['pronouns'] ?? '');
        if ($v === 'other') {
            $o = trim((string) ($this->data['pronouns_other'] ?? ''));
            return $o !== '' ? $o : 'Other';
        }
        return $v !== '' ? (FieldMap::PRONOUNS[$v] ?? $v) : '—';
    }

    private function dispBank(): string
    {
        $v = (string) ($this->data['dd_bank'] ?? '');
        if ($v === 'other') {
            $o = trim((string) ($this->data['dd_bank_other'] ?? ''));
            return $o !== '' ? $o : 'Other';
        }
        return $v !== '' ? (FieldMap::BANKS[$v]['name'] ?? $v) : '—';
    }

    private function certName(string $key): string
    {
        $parts = array_filter([
            $this->data["{$key}_first_name"] ?? '',
            $this->data["{$key}_middle_name"] ?? '',
            $this->data["{$key}_last_name"] ?? '',
        ]);
        $n = trim(implode(' ', $parts));
        return $n === '' ? '—' : $n;
    }
}
