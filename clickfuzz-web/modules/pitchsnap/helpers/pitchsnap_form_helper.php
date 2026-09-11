<?php
defined('BASEPATH') or exit('No direct script access allowed');

function clickfuzz_web_form_key($value, $fallback = 'field')
{
    $value = strtolower(trim((string) $value));
    if (function_exists('iconv')) {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if ($ascii !== false) { $value = $ascii; }
    }
    $value = preg_replace('/[^a-z0-9]+/', '_', $value);
    $value = trim((string) $value, '_');
    if ($value === '' || !preg_match('/^[a-z]/', $value)) {
        $value = $fallback . ($value !== '' ? '_' . $value : '');
    }
    return substr($value, 0, 100);
}

function clickfuzz_web_normalize_quote_questions(array $items)
{
    $allowed = ['text','textarea','number','email','phone','select','radio','checkbox','yes_no'];
    $used    = [];
    $result  = [];

    foreach ($items as $index => $item) {
        if (!is_array($item)) { continue; }
        $label = mb_substr(strip_tags((string) ($item['label'] ?? '')), 0, 500);
        $type  = in_array($item['type'] ?? '', $allowed, true) ? $item['type'] : 'text';
        $raw_key = trim((string) ($item['key'] ?? ''));
        $base  = clickfuzz_web_form_key($raw_key !== '' ? $raw_key : $label, 'field_' . ((int) $index + 1));
        $key   = $base;
        $n     = 2;
        while (isset($used[$key])) {
            $suffix = '_' . $n++;
            $key = substr($base, 0, 100 - strlen($suffix)) . $suffix;
        }
        $used[$key] = true;

        $options = is_array($item['options'] ?? null) ? $item['options'] : [];
        $options = array_values(array_map(function ($option) {
            return mb_substr(strip_tags((string) $option), 0, 200);
        }, $options));

        $result[] = [
            'key'     => $key,
            'label'   => $label,
            'type'    => $type,
            'options' => $options,
        ];
    }

    return $result;
}

function clickfuzz_web_form_destination(array $destinations, $label, $ghl_key, $mode)
{
    foreach ($destinations as $destination) {
        $row = is_object($destination) ? get_object_vars($destination) : (array) $destination;
        if (($row['mode'] ?? '') !== $mode) { continue; }
        if ($ghl_key !== '' && ($row['ghl_key'] ?? '') === $ghl_key) { return $row; }
        if ($ghl_key === '' && strcasecmp((string) ($row['label'] ?? ''), $label) === 0) { return $row; }
    }
    return null;
}

function clickfuzz_web_form_field($label, $type, $data_key, $destination, $required, $source = 'system:canonical')
{
    return [
        'label'         => $label,
        'type'          => $type,
        'data_key'      => $data_key,
        'source'        => $source,
        'ghl_dest_id'   => $destination ? (int) $destination['id'] : null,
        'ghl_field'     => $destination ? (string) $destination['ghl_key'] : '',
        'ghl_dest_mode' => $destination ? (string) $destination['mode'] : '',
        'required'      => (bool) $required,
        'options'       => [],
    ];
}

function clickfuzz_web_canonical_form_fields($form_type, array $destinations)
{
    $first = clickfuzz_web_form_destination($destinations, 'First Name', 'firstName', 'single');
    $last  = clickfuzz_web_form_destination($destinations, 'Last Name', 'lastName', 'single');
    $email = clickfuzz_web_form_destination($destinations, 'Email', 'email', 'single');
    $phone = clickfuzz_web_form_destination($destinations, 'Phone', 'phone', 'single');
    $qrc   = clickfuzz_web_form_destination($destinations, 'Quote Content', '', 'multiple');

    if ($form_type === 'quote') {
        return [
            clickfuzz_web_form_field('First Name', 'text', 'first_name', $first, true),
            clickfuzz_web_form_field('Last Name', 'text', 'last_name', $last, true),
            clickfuzz_web_form_field('Phone', 'phone', 'phone', $phone, true),
            clickfuzz_web_form_field('Email', 'email', 'email', $email, true),
            clickfuzz_web_form_field('Project / Quote Details', 'textarea', 'project_quote_details', $qrc, false),
        ];
    }

    return [
        clickfuzz_web_form_field('First Name', 'text', 'first_name', $first, true),
        clickfuzz_web_form_field('Last Name', 'text', 'last_name', $last, true),
        clickfuzz_web_form_field('Email', 'email', 'email', $email, true),
        clickfuzz_web_form_field('Phone', 'phone', 'phone', $phone, true),
        clickfuzz_web_form_field('Message', 'textarea', 'message', $qrc, false),
    ];
}

function clickfuzz_web_legacy_form_names($form_type)
{
    return $form_type === 'quote'
        ? ['request a quote', 'quote form']
        : ['contact form'];
}

function clickfuzz_web_initialize_canonical_forms($model, $site_id)
{
    $site_id      = (int) $site_id;
    $forms        = $model->get_forms_for_site($site_id);
    $destinations = $model->get_ghl_destinations($site_id);
    $result       = [];

    foreach (['quote', 'contact'] as $form_type) {
        $canonical = [];
        foreach ($forms as $form) {
            if (($form->form_type ?? '') === $form_type) { $canonical[] = $form; }
        }

        if ($canonical) {
            $chosen = array_shift($canonical);
            foreach ($canonical as $duplicate) {
                $model->update_form((int) $duplicate->id, ['form_type' => 'custom']);
                $duplicate->form_type = 'custom';
            }
            $result[$form_type] = $chosen;
            continue;
        }

        $legacy_names = clickfuzz_web_legacy_form_names($form_type);
        $chosen = null;
        foreach ($forms as $form) {
            if (($form->form_type ?? '') !== 'system') { continue; }
            if (in_array(strtolower(trim((string) ($form->name ?? ''))), $legacy_names, true)) {
                $chosen = $form;
                break;
            }
        }

        if ($chosen) {
            $model->update_form((int) $chosen->id, ['form_type' => $form_type]);
            $chosen->form_type = $form_type;
            $result[$form_type] = $chosen;
            continue;
        }

        $name = $form_type === 'quote' ? 'Quote Form' : 'Contact Form';
        $id = $model->create_form([
            'site_id'   => $site_id,
            'name'      => $name,
            'form_type' => $form_type,
            'fields'    => json_encode(clickfuzz_web_canonical_form_fields($form_type, $destinations)),
            'settings'  => json_encode([
                'submit_label'   => $form_type === 'quote' ? 'Request a Quote' : 'Send Message',
                'success_message'=> 'Thank you! We\'ll be in touch soon.',
            ]),
        ]);
        $created = $model->get_form($id);
        if ($created) {
            $forms[] = $created;
            $result[$form_type] = $created;
        }
    }

    return $result;
}

function clickfuzz_web_quote_field_type($type, array $options)
{
    if ($type === 'radio') { return ['select', $options]; }
    if ($type === 'checkbox') { return ['multi_select', $options]; }
    if ($type === 'yes_no') { return ['select', ['Yes', 'No']]; }
    $allowed = ['text','textarea','number','email','phone','select'];
    return [in_array($type, $allowed, true) ? $type : 'text', $options];
}

function clickfuzz_web_merge_onboarding_quote_fields(array $existing, array $questions, $qrc_destination)
{
    $source = 'onboarding:forms.quote_fields';
    $owned_positions = [];
    foreach ($existing as $index => $field) {
        if (($field['source'] ?? '') === $source) { $owned_positions[] = $index; }
    }

    $insert_at = $owned_positions ? min($owned_positions) : count($existing);
    if (!$owned_positions) {
        foreach ($existing as $index => $field) {
            $key = (string) ($field['data_key'] ?? '');
            $label_key = clickfuzz_web_form_key($field['label'] ?? '');
            if ($key === 'project_quote_details' || in_array($label_key, ['project_quote_details','project_details','details'], true)) {
                $insert_at = $index;
                break;
            }
        }
    }

    $owned = [];
    foreach ($questions as $question) {
        [$type, $options] = clickfuzz_web_quote_field_type($question['type'], $question['options']);
        $owned[] = [
            'label'         => $question['label'],
            'type'          => $type,
            'options'       => $options,
            'data_key'      => $question['key'],
            'source'        => $source,
            'ghl_dest_id'   => $qrc_destination ? (int) $qrc_destination['id'] : null,
            'ghl_field'     => $qrc_destination ? (string) $qrc_destination['ghl_key'] : '',
            'ghl_dest_mode' => $qrc_destination ? (string) $qrc_destination['mode'] : 'multiple',
            'required'      => false,
        ];
    }

    $result = [];
    $inserted = false;
    foreach ($existing as $index => $field) {
        if (!$inserted && $index >= $insert_at) {
            array_push($result, ...$owned);
            $inserted = true;
        }
        if (($field['source'] ?? '') === $source) { continue; }
        $result[] = $field;
    }
    if (!$inserted) { array_push($result, ...$owned); }
    return $result;
}

function clickfuzz_web_sync_onboarding_quote_form($model, $site_id, $raw_value)
{
    $forms = clickfuzz_web_initialize_canonical_forms($model, (int) $site_id);
    $quote = $forms['quote'] ?? null;
    if (!$quote) { return false; }

    $items = is_string($raw_value) ? json_decode($raw_value, true) : $raw_value;
    $questions = clickfuzz_web_normalize_quote_questions(is_array($items) ? $items : []);
    $destinations = $model->get_ghl_destinations((int) $site_id);
    $qrc = clickfuzz_web_form_destination($destinations, 'Quote Content', '', 'multiple');
    $existing = json_decode($quote->fields ?? '[]', true);
    $existing = is_array($existing) ? $existing : [];
    $merged = clickfuzz_web_merge_onboarding_quote_fields($existing, $questions, $qrc);

    if ($merged !== $existing) {
        $model->update_form((int) $quote->id, ['fields' => json_encode($merged)]);
    }
    return true;
}

function clickfuzz_web_form_belongs_to_site($form, $site)
{
    return $form && $site && (int) $form->site_id === (int) $site->id;
}
