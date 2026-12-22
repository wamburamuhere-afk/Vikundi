<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Sentry, 2026-12-21: a bot posted fields as lists (password[]=x) and the public
 * login and registration handlers crashed with TypeErrors. Fields are now read
 * as text; real form values are unchanged.
 */
class RequestInputTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../';

    public static function setUpBeforeClass(): void
    {
        require_once self::ROOT . 'includes/request_input.php';
        require_once self::ROOT . 'includes/registration_validator.php';
    }

    public function testTextStaysTextAndAnythingElseIsEmpty(): void
    {
        $this->assertSame('Juma', vk_input_str('Juma'));
        $this->assertSame(' 0712 ', vk_input_str(' 0712 '));
        $this->assertSame('12', vk_input_str(12));
        $this->assertSame('', vk_input_str(['x']));
        $this->assertSame('', vk_input_str(null));
        $this->assertSame('', vk_input_str(true));
    }

    public function testLanguageIsEnOrSwElseTheDefault(): void
    {
        $this->assertSame('en', vk_input_lang('en'));
        $this->assertSame('sw', vk_input_lang('sw'));
        $this->assertSame('sw', vk_input_lang(null));
        $this->assertSame('sw', vk_input_lang(['en']));
        $this->assertSame('sw', vk_input_lang('fr'));
        $this->assertSame('en', vk_input_lang('fr', 'en'));
    }

    public function testFormFieldsAreTextExceptTheNamedLists(): void
    {
        $post = [
            'first_name'  => 'Asha',
            'password'    => ['x'],                     // a bot
            'child_name'  => ['Neema', ['deep']],       // a list, one bad entry
            'child_age'   => 'not-a-list',
            'csrf_token'  => 'abc',
        ];
        $clean = vk_input_scalars($post, ['child_name', 'child_age']);
        $this->assertSame('Asha', $clean['first_name']);
        $this->assertSame('', $clean['password']);
        $this->assertSame(['Neema', ''], $clean['child_name']);
        $this->assertSame([], $clean['child_age']);
        $this->assertSame('abc', $clean['csrf_token']);
        $this->assertArrayNotHasKey('email', $clean, 'a missing field stays missing');
    }

    public function testARealRegistrationPostIsUnchanged(): void
    {
        $post = [
            'first_name' => 'Asha', 'last_name' => 'Juma', 'phone' => '0712345678',
            'preferred_language' => 'sw', 'child_name' => ['Neema', 'Baraka'], 'child_age' => ['5', '7'],
        ];
        $this->assertSame($post, vk_input_scalars($post, ['child_name', 'child_dob', 'child_age', 'child_gender']));
    }

    public function testTheValidatorAnswersABotPostInsteadOfCrashing(): void
    {
        $bot = vk_input_scalars(['first_name' => ['x'], 'password' => ['y']], ['child_name']);
        $errors = validate_registration_input($bot, [], vk_input_lang($bot['preferred_language'] ?? null), true, true, true, false);
        $this->assertNotEmpty($errors);
    }

    private static function code(string $rel): string
    {
        $out = '';
        foreach (token_get_all((string) file_get_contents(self::ROOT . $rel)) as $t) {
            if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $out .= is_array($t) ? $t[1] : $t;
        }
        return $out;
    }

    public function testHandlersReadFieldsAsText(): void
    {
        $login = self::code('actions/login.php');
        $this->assertStringContainsString("trim(vk_input_str(\$_POST['username'] ?? null))", $login);
        $this->assertStringContainsString("vk_input_str(\$_POST['password'] ?? null)", $login);

        $reg = self::code('actions/process_registration.php');
        $this->assertStringContainsString("\$_POST = vk_input_scalars(\$_POST, ['child_name', 'child_dob', 'child_age', 'child_gender']);", $reg);
        $this->assertStringContainsString("\$preferred_language = vk_input_lang(\$_POST['preferred_language'] ?? null);", $reg);
        $this->assertStringNotContainsString("? \$_POST['preferred_language'] : 'en'", $reg);
    }
}
