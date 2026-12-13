<?php

namespace Tests\Unit;

use App\Support\CmsTextFormatter;
use PHPUnit\Framework\TestCase;

class CmsTextFormatterTest extends TestCase
{
    public function test_formats_all_supported_tags_including_maroon(): void
    {
        $input = '[accent]A[/accent] [crimson]B[/crimson] [mint]C[/mint] [cream]D[/cream] [maroon]E[/maroon] [gold]F[/gold] [bold]G[/bold] [italic]H[/italic] [underline]I[/underline] [badge]J[/badge]';
        $output = (string) CmsTextFormatter::format($input);

        $this->assertStringContainsString('<span class="text-maroon dark:text-mint font-semibold">A</span>', $output);
        $this->assertStringContainsString('<span class="text-crimson font-bold">B</span>', $output);
        $this->assertStringContainsString('<span class="text-mint font-bold">C</span>', $output);
        $this->assertStringContainsString('<span class="text-[var(--accent-cream)] font-bold">D</span>', $output);
        $this->assertStringContainsString('<span class="text-maroon dark:text-crimson font-bold">E</span>', $output);
        $this->assertStringContainsString('<span class="text-amber-500 font-bold">F</span>', $output);
        $this->assertStringContainsString('<strong class="font-bold text-[var(--heading)]">G</strong>', $output);
        $this->assertStringContainsString('<em class="italic">H</em>', $output);
        $this->assertStringContainsString('<span class="underline decoration-crimson/50 underline-offset-4 font-semibold">I</span>', $output);
        $this->assertStringContainsString('border-maroon/15 dark:border-mint/25">J</span>', $output);
    }

    public function test_respects_preserve_newlines_false(): void
    {
        $withBreaks = (string) CmsTextFormatter::format("Line 1\nLine 2", true);
        $withoutBreaks = (string) CmsTextFormatter::format("Line 1\nLine 2", false);

        $this->assertStringContainsString('<br />', $withBreaks);
        $this->assertStringNotContainsString('<br', $withoutBreaks);
    }

    public function test_handles_null_and_empty_strings_safely(): void
    {
        $this->assertSame('', (string) CmsTextFormatter::format(null));
        $this->assertSame('', (string) CmsTextFormatter::format(''));
    }

    public function test_handles_nested_and_unclosed_tags_gracefully(): void
    {
        $input = '[bold]Inner [accent]Value[/accent][/bold] and [maroon]Unclosed';
        $output = (string) CmsTextFormatter::format($input);

        $this->assertStringContainsString('<strong class="font-bold text-[var(--heading)]">Inner <span class="text-maroon dark:text-mint font-semibold">Value</span></strong>', $output);
        $this->assertStringContainsString('[maroon]Unclosed', $output);
    }

    public function test_escapes_xss_and_event_handler_payloads(): void
    {
        $payload = '[bold]<script>alert(1)</script>[/bold] <img src=x onerror="alert(2)">';
        $output = (string) CmsTextFormatter::format($payload);

        $this->assertStringNotContainsString('<script>', $output);
        $this->assertStringNotContainsString('<img', $output);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $output);
        $this->assertStringContainsString('&lt;img src=x onerror=&quot;alert(2)&quot;&gt;', $output);
    }
}
