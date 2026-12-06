<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Support\TextEntities;

/** Acento como letra, não como entidade HTML (ADR 0778): "Marília", nunca "Mar&iacute;lia". */
final class TextEntitiesTest extends TestCase
{
    public function testAccentStaysLetterAndDangerousCharactersAreEscaped(): void
    {
        self::assertSame('Marília', TextEntities::clean('Marília'));
        self::assertSame('Conceição Ávila', TextEntities::clean('Conceição Ávila'));
        self::assertSame('D&#039;Ávila &amp; Cia &lt;b&gt;', TextEntities::clean("D'Ávila & Cia <b>"));
        self::assertSame('&quot;x&quot;', TextEntities::clean('"x"'));
    }

    public function testAlreadyEncodedAccentIsRepairedWithoutDoubleEscaping(): void
    {
        self::assertSame('Marília', TextEntities::clean('Mar&iacute;lia'));
        self::assertSame('José &amp; Cia', TextEntities::clean('José &amp; Cia'));
        self::assertSame('D&#039;Ávila', TextEntities::clean('D&#039;&Aacute;vila'));
        self::assertSame(TextEntities::clean('Mar&iacute;lia'), TextEntities::clean(TextEntities::clean('Mar&iacute;lia')));
    }

    public function testOnlyLetterEntitiesAreDecoded(): void
    {
        self::assertSame('Marília íí 1º', TextEntities::decodeLetters('Mar&iacute;lia &#237;&#xED; 1&ordm;'));
        self::assertSame('&amp; &lt;script&gt; &quot; &#039; &#39; &nbsp; &#10;', TextEntities::decodeLetters('&amp; &lt;script&gt; &quot; &#039; &#39; &nbsp; &#10;'));
        self::assertSame('Marília', TextEntities::decodeLetters('Mar&amp;iacute;lia'), 'escapado duas vezes');
        self::assertSame('&amp;lt; &amp;amp; &amp;foo;', TextEntities::decodeLetters('&amp;lt; &amp;amp; &amp;foo;'));
        self::assertTrue(TextEntities::hasLetterEntity('Mar&iacute;lia'));
        self::assertFalse(TextEntities::hasLetterEntity('Marília &amp;'));
    }

    public function testFormArrayKeepsOldFilterShape(): void
    {
        self::assertSame(
            ['name' => 'Marília', 'n' => '5', 'none' => '', 'yes' => '1', 'list' => ['Mar&iacute;' => 'São']],
            TextEntities::cleanArray(['name' => 'Mar&iacute;lia', 'n' => 5, 'none' => null, 'yes' => true, 'list' => ['Mar&iacute;' => 'S&atilde;o']])
        );
    }

    public function testSanitizeKeepPasswordKeepsAccentAndPassword(): void
    {
        $clean = sanitize_keep_password(['first_name' => 'Marília', 'password' => 'a&b<í']);
        self::assertSame('Marília', $clean['first_name']);
        self::assertSame('a&b<í', $clean['password']);
    }
}
