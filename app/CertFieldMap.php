<?php

declare(strict_types=1);

namespace Legends;

/**
 * Canonical definition of every field on the STAFF CERTIFICATION UPDATE
 * form (public/certs.php) — the single source of truth shared by
 * CertValidator and CertPdfBuilder.
 */
final class CertFieldMap
{
    /** Named certifications, each gated by a yes/no question ({key}_has). */
    public const CERTS = [
        'smartserve' => ['label' => 'Smart Serve Certification', 'provider' => false, 'code' => 'SS'],
        'foodsafety' => ['label' => 'Food Safety Certification', 'provider' => true,  'code' => 'FS'],
    ];

    /** Maximum number of "other certification" rows a user may add. */
    public const MAX_OTHER = 6;

    /** Work/study permit types (same codes as the onboarding form). */
    public const PERMIT_TYPES = [
        'work'  => 'Work Permit',
        'study' => 'Study Permit',
    ];

    /**
     * Flat map of every scalar field: key => rule spec (same shape as
     * FieldMap::fields()). Base requiredness only — conditional rules
     * (held certs, permit yes, expired permit) live in CertValidator.
     */
    public static function fields(): array
    {
        $f = [
            // --- Consent ---------------------------------------------------
            'privacy_ack' => ['label' => 'Privacy Notice consent', 'rule' => 'checkbox', 'required' => true],

            // --- Identity (to match the HR record) --------------------------
            'first_name'    => ['label' => 'First Name (Legal)',  'rule' => 'name', 'required' => true,  'len' => 60],
            'middle_name'   => ['label' => 'Middle Name (Legal)', 'rule' => 'name', 'required' => false, 'len' => 60],
            'last_name'     => ['label' => 'Last Name (Legal)',   'rule' => 'name', 'required' => true,  'len' => 60],
            'primary_email' => ['label' => 'Email Address',       'rule' => 'email', 'required' => true],
            'mobile_phone'  => ['label' => 'Mobile Phone Number', 'rule' => 'tel',  'required' => true],
            'position'      => ['label' => 'Position / Role',     'rule' => 'text', 'required' => false, 'len' => 80],

            // --- Work / study permit (yes → details + upload) ---------------
            'permit_has'     => ['label' => 'Working on a work/study permit', 'rule' => 'yesno', 'required' => true],
            'permit_type'    => ['label' => 'Permit Type',        'rule' => 'select', 'required' => false, 'options' => self::PERMIT_TYPES],
            'permit_number'  => ['label' => 'Permit Number',      'rule' => 'text', 'required' => false, 'len' => 40],
            'permit_issued'  => ['label' => 'Permit Issued Date', 'rule' => 'date', 'required' => false],
            'permit_expiry'  => ['label' => 'Permit Expiry Date', 'rule' => 'date', 'required' => false],
            // IRCC block (only when the permit is expired)
            'ircc_letter_id' => ['label' => 'IRCC Letter ID',     'rule' => 'text', 'required' => false, 'len' => 40],

            // --- Declaration -------------------------------------------------
            'declaration_ack' => ['label' => 'Declaration acknowledgement', 'rule' => 'checkbox', 'required' => true],
            'employee_name'   => ['label' => 'Employee Name (typed)', 'rule' => 'name', 'required' => true, 'len' => 120],
            'signature_date'  => ['label' => 'Date', 'rule' => 'date', 'required' => true],
        ];

        // Named certifications: yes/no gate + per-group details.
        foreach (self::CERTS as $key => $meta) {
            $f["{$key}_has"]     = ['label' => "{$meta['label']} held", 'rule' => 'yesno', 'required' => true];
            $f["{$key}_cert_id"] = ['label' => "{$meta['label']} – Certificate ID", 'rule' => 'text', 'required' => false, 'len' => 60];
            $f["{$key}_issued"]  = ['label' => "{$meta['label']} – Issued Date", 'rule' => 'date', 'required' => false];
            $f["{$key}_expiry"]  = ['label' => "{$meta['label']} – Expiry Date", 'rule' => 'date', 'required' => false];
            if ($meta['provider']) {
                $f["{$key}_provider"] = ['label' => "{$meta['label']} – Training Provider", 'rule' => 'text', 'required' => false, 'len' => 80];
            }
        }

        // Other certifications (repeatable rows, flat-named other_{i}_*).
        for ($i = 1; $i <= self::MAX_OTHER; $i++) {
            $f["other_{$i}_name"]     = ['label' => "Other Certification #{$i} – Name", 'rule' => 'text', 'required' => false, 'len' => 80];
            $f["other_{$i}_provider"] = ['label' => "Other Certification #{$i} – Training Provider", 'rule' => 'text', 'required' => false, 'len' => 80];
            $f["other_{$i}_cert_id"]  = ['label' => "Other Certification #{$i} – Certificate ID", 'rule' => 'text', 'required' => false, 'len' => 60];
            $f["other_{$i}_issued"]   = ['label' => "Other Certification #{$i} – Issued Date", 'rule' => 'date', 'required' => false];
            $f["other_{$i}_expiry"]   = ['label' => "Other Certification #{$i} – Expiry Date", 'rule' => 'date', 'required' => false];
        }

        return $f;
    }

    /**
     * File-upload fields: key => [label, kind, required]. All requiredness
     * here is conditional and enforced by CertValidator::isFileRequired().
     */
    public static function files(): array
    {
        $files = [
            'smartserve_document' => ['label' => 'Smart Serve certificate',  'kind' => 'doc', 'required' => false],
            'foodsafety_document' => ['label' => 'Food Safety certificate',  'kind' => 'doc', 'required' => false],
            'permit_document'     => ['label' => 'Work/Study Permit',        'kind' => 'doc', 'required' => false],
            'ircc_document'       => ['label' => 'IRCC letter',              'kind' => 'doc', 'required' => false],
        ];
        for ($i = 1; $i <= self::MAX_OTHER; $i++) {
            $files["other_{$i}_document"] = ['label' => "Other certification #{$i}", 'kind' => 'doc', 'required' => false];
        }
        return $files;
    }

    /** Convenience: label for a field key (falls back to a prettified key). */
    public static function label(string $key): string
    {
        $fields = self::fields();
        if (isset($fields[$key]['label'])) {
            return $fields[$key]['label'];
        }
        $files = self::files();
        if (isset($files[$key]['label'])) {
            return $files[$key]['label'];
        }
        return ucwords(str_replace('_', ' ', $key));
    }
}
