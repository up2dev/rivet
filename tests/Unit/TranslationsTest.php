<?php

namespace Rivet\Tests\Unit;

use Illuminate\Support\Arr;
use PHPUnit\Framework\TestCase;

class TranslationsTest extends TestCase
{
    public function test_the_french_texts_are_complete(): void
    {
        $lang = __DIR__.'/../../resources/lang';

        foreach (glob("{$lang}/fr/*.php") as $path) {
            $french = require $path;
            $english = require "{$lang}/en/".basename($path);

            $this->assertSame(array_keys($english), array_keys($french), basename($path));

            foreach ($english as $key => $text) {
                $this->assertSame($this->placeholders($text), $this->placeholders($french[$key]), $key);
            }
        }
    }

    /**
     * @return string[]
     */
    private function placeholders(string $text): array
    {
        preg_match_all('/(?<!\w):[a-z]+/', $text, $matches);

        return Arr::sort($matches[0]);
    }
}
