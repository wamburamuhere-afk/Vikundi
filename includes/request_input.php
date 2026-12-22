<?php
/**
 * includes/request_input.php — read form fields as plain text.
 *
 * Why (Sentry, 21 Dec 2026): a bot posted fields as lists (password[]=x), and
 * the public login and registration handlers crashed with TypeErrors
 * (trim(), password_verify()) instead of answering "invalid input". A real
 * form only sends text, so reading every single-value field as text — a list
 * in its place counts as empty — changes nothing for real users and turns the
 * bad request into the normal "please fill in…" message.
 *
 * Nothing here touches the database.
 */

if (!function_exists('vk_input_str')) {
    /** A field as text: text as is, a number as text, anything else (missing, list) as ''. */
    function vk_input_str($v): string
    {
        if (is_string($v)) {
            return $v;
        }
        if (is_int($v) || is_float($v)) {
            return (string) $v;
        }
        return '';
    }
}

if (!function_exists('vk_input_lang')) {
    /** 'en' or 'sw'; anything else (missing, a list, another code) gives $default. */
    function vk_input_lang($v, string $default = 'sw'): string
    {
        return in_array($v, ['en', 'sw'], true) ? $v : $default;
    }
}

if (!function_exists('vk_input_scalars')) {
    /**
     * A copy of $src (e.g. $_POST) where every field is text, except the ones
     * named in $listKeys (e.g. child_name for child_name[]), which are lists
     * of text. A list where text belongs becomes '', text where a list belongs
     * becomes [], and anything nested deeper becomes ''.
     *
     * @param array<string,mixed> $src
     * @param string[]            $listKeys
     * @return array<string,string|array<int|string,string>>
     */
    function vk_input_scalars(array $src, array $listKeys = []): array
    {
        $out = [];
        foreach ($src as $key => $v) {
            if (in_array((string) $key, $listKeys, true)) {
                $out[$key] = is_array($v) ? array_map('vk_input_str', $v) : [];
            } else {
                $out[$key] = vk_input_str($v);
            }
        }
        return $out;
    }
}
