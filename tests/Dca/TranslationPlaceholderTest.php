<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Dca;

use PHPUnit\Framework\TestCase;

/**
 * Contao runs vsprintf() on labels of "contao_*" domains: only positional %s
 * placeholders work.
 */
class TranslationPlaceholderTest extends TestCase
{
    public function testLabelsSurviveVsprintf(): void
    {
        foreach (glob(__DIR__.'/../../contao/languages/*/*.xlf') as $file) {
            $xml = simplexml_load_file($file);
            $xml->registerXPathNamespace('x', 'urn:oasis:names:tc:xliff:document:1.2');

            foreach ($xml->xpath('//x:trans-unit') as $unit) {
                foreach ([(string) $unit->source, (string) $unit->target] as $text) {
                    $count = preg_match_all('/%(?!%)/', $text);
                    $this->assertDoesNotMatchRegularExpression('/%[a-z]+%/i', $text, basename($file).' '.$unit['id']);
                    vsprintf($text, array_fill(0, $count, 'x'));
                }
            }
        }

        $this->addToAssertionCount(1);
    }

    public function testTemplatesPassPositionalParameters(): void
    {
        foreach (glob(__DIR__.'/../../contao/templates/*/*.twig') as $file) {
            $this->assertDoesNotMatchRegularExpression('/\\|trans\\(\\{/', file_get_contents($file), basename($file));
        }
    }
}
