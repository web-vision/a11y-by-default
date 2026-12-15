<?php

declare(strict_types=1);

namespace FGTCLB\A11yByDefault\Tests\Unit\Frontend;

use FGTCLB\A11yByDefault\Frontend\ContentElementMarkers;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ContentElementMarkersTest extends UnitTestCase
{
    #[Test]
    public function wrapsTheContentInTheMarkersOfTheContentElement(): void
    {
        $subject = new ContentElementMarkers();

        $this->assertSame('<!--a11y-ce:918--><p>Text</p><!--/a11y-ce:918-->', $subject->wrap('<p>Text</p>', 918));
    }

    #[Test]
    public function stripsNestedMarkersAndKeepsEverythingElse(): void
    {
        $subject = new ContentElementMarkers();
        $content = '<!--a11y-ce:1--><div><!-- a comment --><!--a11y-ce:2--><p>Text</p><!--/a11y-ce:2--></div><!--/a11y-ce:1-->';

        $this->assertSame('<div><!-- a comment --><p>Text</p></div>', $subject->strip($content));
    }
}
