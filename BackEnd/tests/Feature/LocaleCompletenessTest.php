<?php

namespace Tests\Feature;

use Tests\TestCase;

class LocaleCompletenessTest extends TestCase
{
    private function leaves(array $tree, string $prefix = ''): array
    {
        $result = [];
        foreach ($tree as $key => $value) {
            $name = $prefix === '' ? (string) $key : "$prefix.$key";
            $result += is_array($value) ? $this->leaves($value, $name) : [$name => $value];
        }
        ksort($result);
        return $result;
    }

    private function placeholders(string $text): array
    {
        return array_map(function ($form) {
            preg_match_all('/(?<![a-zA-Z_0-9]):[a-zA-Z_][a-zA-Z_0-9]*|\{[^{}]+\}/u', $form, $matches);
            sort($matches[0]);
            return $matches[0];
        }, explode('|', $text));
    }

    public function test_backend_keys_placeholders_match(): void
    {
        $loader = $this->app['translation.loader'];
        $this->assertDirectoryExists(lang_path('zh-Hans'));
        $this->assertDirectoryExists(lang_path('ta'));
        // These are the registered frontend locales backed by API translations.
        foreach (glob(lang_path('*'), GLOB_ONLYDIR) as $directory) {
            $locale = basename($directory);
            foreach (['messages', 'cash_out', 'validation'] as $group) {
                $english = $this->leaves($loader->load('en', $group));
                $own = $loader->load($locale, $group);
                // Old locales deliberately use Laravel's English validation
                // fallback; the new complete locale must supply all its keys.
                $effective = in_array($locale, ['zh-Hans', 'ta'], true) ? $own : array_replace_recursive($loader->load('en', $group), $own);
                $translated = $this->leaves($effective);
                foreach ($translated as $key => $text) {
                    $this->assertIsString($text, "$locale.$group.$key");
                    $this->assertNotSame('', trim($text), "$locale.$group.$key");
                    $this->assertDoesNotMatchRegularExpression('/\?{2,}|\x{FFFD}|Ã[\x{0080}-\x{00BF}]|Â[\x{0080}-\x{00BF}]/u', $text, "$locale.$group.$key");
                }
                foreach ($english as $key => $source) {
                    $label = "$locale.$group.$key";
                    $this->assertArrayHasKey($key, $translated, $label);
                    $this->assertIsString($translated[$key], $label);
                    $this->assertNotSame('', trim($translated[$key]), $label);
                    $this->assertDoesNotMatchRegularExpression('/\x{FFFD}|Ã[\x{0080}-\x{00BF}]|Â[\x{0080}-\x{00BF}]/u', $translated[$key], $label);
                    $this->assertSame($this->placeholders($source), $this->placeholders($translated[$key]), $label);
                    if (in_array($locale, ['zh-Hans', 'ta'], true)) {
                        $this->assertNotSame($source, $translated[$key], "Untranslated $label");
                        $this->assertMatchesRegularExpression($locale === 'ta' ? '/[\x{0B80}-\x{0BFF}]/u' : '/[\x{4E00}-\x{9FFF}]/u', $translated[$key], "Missing native script $label");
                    }
                }
            }
        }
    }

    public function test_tamil_api_and_framework_validation_use_tamil(): void
    {
        $this->withHeaders(['X-App-Locale' => 'ta'])
            ->postJson('/api/auth/login', [])->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'தொலைபேசி எண் இல்லையெனில் மின்னஞ்சல் தேவை.')
            ->assertJsonPath('errors.password.0', 'கடவுச்சொல் தேவை.');

        $this->app->setLocale('ta');
        $this->assertSame('1 நெகிழி பொருள் மறுசுழற்சி செய்யப்பட்டது.', __('messages.recycled_item', ['material' => __('messages.materials.plastic')]));
        $this->assertSame('500 புள்ளிகள் உங்கள் இருப்புக்குத் திரும்பச் சேர்க்கப்பட்டன.', __('cash_out.mail_refunded', ['points' => 500]));
        $this->assertSame('அளவு 5 இன் மடங்காக இருக்க வேண்டும்.', $this->app['validator']->make(['quantity' => 7], ['quantity' => 'multiple_of:5'], [], ['quantity' => 'அளவு'])->errors()->first());
    }

    public function test_chinese_api_and_framework_validation_use_chinese(): void
    {
        $this->withHeaders(['X-App-Locale' => 'zh-Hans'])
            ->postJson('/api/auth/login', [])->assertStatus(422)
            ->assertJsonPath('errors.email.0', '未填写手机号码时，电子邮箱不能为空。')
            ->assertJsonPath('errors.password.0', '密码不能为空。');

        $this->app->setLocale('zh-Hans');
        $this->assertSame('已回收 1 件塑料物品', __('messages.recycled_item', ['material' => __('messages.materials.plastic')]));
        $this->assertSame('已将 500 积分退回您的余额。', __('cash_out.mail_refunded', ['points' => 500]));
        $this->assertSame('数量必须是 5 的倍数。', $this->app['validator']->make(['quantity' => 7], ['quantity' => 'multiple_of:5'], [], ['quantity' => '数量'])->errors()->first());
    }
}
