<?php

/**
 * Shared HTML field helpers used by the public form pages
 * (public/index.php and public/certs.php). Plain functions, no namespace,
 * so the templates can call them directly.
 */

declare(strict_types=1);

/** Standard input field. Options: type, required, placeholder, help, autocomplete,
 *  inputmode, maxlength, min, max, value, col, validate, phone, readonly, extra. */
function field(string $name, string $label, array $o = []): void
{
    $type = $o['type'] ?? 'text';
    $req  = !empty($o['required']);
    $id   = 'f_' . $name;
    $attrs = ['id="' . $id . '"', 'name="' . htmlspecialchars($name, ENT_QUOTES) . '"', 'type="' . htmlspecialchars($type, ENT_QUOTES) . '"'];
    foreach (['placeholder', 'autocomplete', 'inputmode', 'maxlength', 'min', 'max', 'step', 'value'] as $a) {
        if (isset($o[$a]) && $o[$a] !== '') {
            $attrs[] = $a . '="' . htmlspecialchars((string) $o[$a], ENT_QUOTES) . '"';
        }
    }
    if ($req) {
        $attrs[] = 'data-required="1"';
    }
    if (!empty($o['validate'])) {
        $attrs[] = 'data-validate="' . htmlspecialchars($o['validate'], ENT_QUOTES) . '"';
    }
    if (!empty($o['phone'])) {
        $attrs[] = 'data-phone="1"';
    }
    if (!empty($o['nopaste'])) {
        $attrs[] = 'data-nopaste="1"';
        $attrs[] = 'autocomplete="off"';
        $attrs[] = 'onpaste="return false"';
        $attrs[] = 'ondrop="return false"';
    }
    if (!empty($o['readonly'])) {
        $attrs[] = 'readonly';
    }
    if (!empty($o['autocapitalize'])) {
        $attrs[] = 'autocapitalize="' . htmlspecialchars($o['autocapitalize'], ENT_QUOTES) . '"';
    }
    if (!empty($o['extra'])) {
        $attrs[] = $o['extra'];
    }
    $col = isset($o['col']) ? ' col-' . (int) $o['col'] : '';
    // A conditional field hides the WHOLE group (label + input), not just the
    // input — so a stray label never shows with no field under it.
    $wrap = !empty($o['cond']) ? ' ' . $o['cond'] . ' hidden' : '';
    echo '<div class="field' . $col . '"' . $wrap . '>';
    echo '<label for="' . $id . '">' . htmlspecialchars($label, ENT_QUOTES) . ($req ? ' <span class="req" aria-hidden="true">*</span>' : '') . '</label>';
    echo '<input ' . implode(' ', $attrs) . ' aria-describedby="' . $id . '-err">';
    if (!empty($o['help'])) {
        echo '<p class="help">' . htmlspecialchars($o['help'], ENT_QUOTES) . '</p>';
    }
    echo '<p class="err" id="' . $id . '-err" role="alert"></p></div>';
}

/** <select> field. $options is value=>label. */
function selectField(string $name, string $label, array $options, array $o = []): void
{
    $req = !empty($o['required']);
    $id  = 'f_' . $name;
    $col = isset($o['col']) ? ' col-' . (int) $o['col'] : '';
    $placeholder = $o['placeholder'] ?? 'Select…';
    echo '<div class="field' . $col . '">';
    echo '<label for="' . $id . '">' . htmlspecialchars($label, ENT_QUOTES) . ($req ? ' <span class="req">*</span>' : '') . '</label>';
    echo '<select id="' . $id . '" name="' . htmlspecialchars($name, ENT_QUOTES) . '"' . ($req ? ' data-required="1"' : '')
        . (!empty($o['extra']) ? ' ' . $o['extra'] : '') . ' aria-describedby="' . $id . '-err">';
    echo '<option value="">' . htmlspecialchars($placeholder, ENT_QUOTES) . '</option>';
    foreach ($options as $val => $lab) {
        $sel = (($o['value'] ?? '') === (string) $val) ? ' selected' : '';
        echo '<option value="' . htmlspecialchars((string) $val, ENT_QUOTES) . '"' . $sel . '>' . htmlspecialchars((string) $lab, ENT_QUOTES) . '</option>';
    }
    echo '</select>';
    if (!empty($o['help'])) {
        echo '<p class="help">' . htmlspecialchars($o['help'], ENT_QUOTES) . '</p>';
    }
    echo '<p class="err" id="' . $id . '-err" role="alert"></p></div>';
}

/** Yes/No radio pair; reveals a target when Yes. */
function yesnoField(string $name, string $label, array $o = []): void
{
    $req = $o['required'] ?? true;
    $reveal = $o['reveal'] ?? '';
    echo '<div class="field col-3 yesno" data-yesno="' . htmlspecialchars($name, ENT_QUOTES) . '">';
    echo '<span class="ynlabel">' . htmlspecialchars($label, ENT_QUOTES) . ($req ? ' <span class="req">*</span>' : '') . '</span>';
    echo '<div class="ynrow">';
    foreach (['yes' => 'Yes', 'no' => 'No'] as $v => $lab) {
        echo '<label class="ynopt"><input type="radio" name="' . htmlspecialchars($name, ENT_QUOTES) . '" value="' . $v . '"'
            . ($req ? ' data-required="1"' : '') . ($reveal ? ' data-reveal="' . htmlspecialchars($reveal, ENT_QUOTES) . '"' : '')
            . '> <span>' . $lab . '</span></label>';
    }
    echo '</div><p class="err" id="f_' . $name . '-err" role="alert"></p></div>';
}

function textareaField(string $name, string $label, array $o = []): void
{
    $req = !empty($o['required']);
    $id = 'f_' . $name;
    echo '<div class="field col-3">';
    echo '<label for="' . $id . '">' . htmlspecialchars($label, ENT_QUOTES) . ($req ? ' <span class="req">*</span>' : '') . '</label>';
    echo '<textarea id="' . $id . '" name="' . htmlspecialchars($name, ENT_QUOTES) . '" rows="' . (int) ($o['rows'] ?? 3) . '" maxlength="' . (int) ($o['maxlength'] ?? 800) . '"'
        . ($req ? ' data-required="1"' : '') . ' aria-describedby="' . $id . '-err"'
        . (!empty($o['placeholder']) ? ' placeholder="' . htmlspecialchars($o['placeholder'], ENT_QUOTES) . '"' : '') . '></textarea>';
    echo '<p class="err" id="' . $id . '-err" role="alert"></p></div>';
}

function fileField(string $name, string $label, array $o = []): void
{
    $req = !empty($o['required']);
    $accept = $o['accept'] ?? '.pdf,.png,.jpg,.jpeg';
    $id = 'f_' . $name;
    echo '<div class="field col-3 filefield" data-file="' . htmlspecialchars($name, ENT_QUOTES) . '">';
    echo '<label for="' . $id . '">' . htmlspecialchars($label, ENT_QUOTES) . ($req ? ' <span class="req">*</span>' : '') . '</label>';
    echo '<input id="' . $id . '" name="' . htmlspecialchars($name, ENT_QUOTES) . '" type="file" accept="' . htmlspecialchars($accept, ENT_QUOTES) . '"'
        . ($req ? ' data-required="1"' : '') . (!empty($o['extra']) ? ' ' . $o['extra'] : '') . ' aria-describedby="' . $id . '-err">';
    echo '<p class="filename" data-filename></p>';
    if (!empty($o['help'])) {
        echo '<p class="help">' . htmlspecialchars($o['help'], ENT_QUOTES) . '</p>';
    }
    echo '<p class="err" id="' . $id . '-err" role="alert"></p></div>';
}
