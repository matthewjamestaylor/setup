<?php

declare(strict_types=1);

namespace Legends;

/**
 * Builds the branded "Certification Update" summary PDF for the staff
 * certification form. Shares all page furniture with BasePdf.
 *
 * Usage:
 *   $path = (new CertPdfBuilder($data, $files, $signaturePath, $meta))->render($workDir);
 */
final class CertPdfBuilder extends BasePdf
{
    public function __construct(array $data, array $files, ?string $signaturePath, array $meta)
    {
        parent::__construct($data, $files, $signaturePath, $meta);
        $this->SetTitle('Legends Global – Staff Certification Update');
        $this->SetCreator('Legends Global Staff Forms');
    }

    protected function docTitle(): string
    {
        return 'CERTIFICATION UPDATE';
    }

    protected function docSubLine(): string
    {
        return 'CONFIDENTIAL – Staff Certification Update';
    }

    public function render(string $workDir): string
    {
        $this->AddPage();

        $this->sectionBar('STAFF MEMBER');
        $this->row([
            ['label' => 'First Name (Legal)', 'value' => $this->disp('first_name')],
            ['label' => 'Middle Name (Legal)', 'value' => $this->disp('middle_name')],
            ['label' => 'Last Name (Legal)', 'value' => $this->disp('last_name')],
        ]);
        $this->row([
            ['label' => 'Email Address', 'value' => $this->disp('primary_email')],
            ['label' => 'Mobile Phone', 'value' => $this->disp('mobile_phone')],
            ['label' => 'Position / Role', 'value' => $this->disp('position')],
        ]);

        // Named certifications
        $this->sectionBar('CERTIFICATIONS');
        foreach (CertFieldMap::CERTS as $key => $meta) {
            $has = $this->data["{$key}_has"] ?? '';
            if ($has === 'yes') {
                $this->subLabel($meta['label'] . ' — Yes');
                $this->row([
                    ['label' => 'Certificate ID', 'value' => $this->disp("{$key}_cert_id")],
                    ['label' => 'Issued', 'value' => $this->disp("{$key}_issued")],
                    ['label' => 'Expiry', 'value' => $this->disp("{$key}_expiry")],
                ]);
                if (!empty($meta['provider'])) {
                    $this->row([['label' => 'Training Provider', 'value' => $this->disp("{$key}_provider")]]);
                }
            } else {
                $this->row([['label' => $meta['label'], 'value' => $has === 'no' ? 'No' : '—']]);
            }
        }

        // Other certifications (repeatable)
        $any = false;
        for ($i = 1; $i <= CertFieldMap::MAX_OTHER; $i++) {
            if (($this->data["other_{$i}_name"] ?? '') === '') {
                continue;
            }
            if (!$any) {
                $this->sectionBar('OTHER CERTIFICATIONS & TRAINING');
                $any = true;
            }
            $this->subLabel('C' . $i . ' — ' . $this->disp("other_{$i}_name"));
            $this->row([
                ['label' => 'Training Provider', 'value' => $this->disp("other_{$i}_provider")],
                ['label' => 'Certificate ID', 'value' => $this->disp("other_{$i}_cert_id")],
                ['label' => 'Issued', 'value' => $this->disp("other_{$i}_issued")],
                ['label' => 'Expiry', 'value' => $this->disp("other_{$i}_expiry")],
            ]);
        }

        // Work / study permit
        $this->sectionBar('WORK / STUDY PERMIT');
        $this->row([['label' => 'Working in Canada on a work or study permit', 'value' => $this->yn('permit_has')]]);
        if (($this->data['permit_has'] ?? '') === 'yes') {
            $this->row([
                ['label' => 'Permit Type', 'value' => CertFieldMap::PERMIT_TYPES[$this->data['permit_type'] ?? ''] ?? '—'],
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

        // Attachments summary
        $this->sectionBar('ATTACHED DOCUMENTS');
        $this->attachmentsList();

        // Declaration
        $this->sectionBar('DECLARATION');
        $this->paragraph(
            'The staff member certified that all information provided is true, complete, and accurate to the '
            . 'best of their knowledge, and acknowledged responsibility to notify Human Resources of any '
            . 'changes to their certifications or work-authorization documents.'
        );
        $this->row([
            ['label' => 'Privacy Notice consent', 'value' => $this->yesNo('privacy_ack')],
            ['label' => 'Declaration acknowledged', 'value' => $this->yesNo('declaration_ack')],
        ]);
        $this->row([
            ['label' => 'Employee Name (typed)', 'value' => $this->disp('employee_name')],
            ['label' => 'Date Signed', 'value' => $this->disp('signature_date')],
        ]);
        $this->signatureBlock();

        $out = rtrim($workDir, '/') . '/certification-update.pdf';
        $this->Output('F', $out);
        return $out;
    }
}
