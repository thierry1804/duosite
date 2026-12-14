<?php

namespace App\Tests\I18n;

use App\I18n\HtmlTranslator;
use PHPUnit\Framework\TestCase;

class HtmlTranslatorTest extends TestCase
{
    private function translator(array $map = []): HtmlTranslator
    {
        return new HtmlTranslator(static fn (string $key) => $map[$key] ?? null);
    }

    public function testDocumentWithoutTranslationIsUnchanged(): void
    {
        $html = "<!DOCTYPE html>\n<html><head><title>Accueil</title><script>if (a < b) { x(\"<p>Texte</p>\") }</script></head>"
            . '<body><p class="a" data-x="1>0">Été &amp; hiver <br/> <em>ici</em></p><svg><text>Avion</text></svg></body></html>';

        self::assertSame($html, $this->translator()->translate($html));
    }

    public function testSentenceWithInlineTagIsOneKey(): void
    {
        $out = $this->translator(['Livrés à <1>Madagascar</1>' => '<1>Madagasikara</1> no anaterana'])
            ->translate('<h1>Livrés à <em class="c">Madagascar</em></h1>');

        self::assertSame('<h1><em class="c">Madagasikara</em> no anaterana</h1>', $out);
    }

    public function testIconsStayOutsideTheKey(): void
    {
        $out = $this->translator(['Demander un devis' => 'Hangataka'])
            ->translate('<a href="/q">Demander un devis <i data-lucide="x"></i></a>');

        self::assertSame('<a href="/q">Hangataka <i data-lucide="x"></i></a>', $out);
    }

    public function testSiblingElementsAreTranslatedSeparately(): void
    {
        $translator = $this->translator(['Tarifs' => 'Sarany', 'Contact' => 'Fifandraisana']);
        $out = $translator->translate("<nav>\n <a>Tarifs</a>\n <a>Contact</a>\n</nav>");

        self::assertSame("<nav>\n <a>Sarany</a>\n <a>Fifandraisana</a>\n</nav>", $out);
    }

    public function testNumbersAndKeptValuesBecomePlaceholders(): void
    {
        $name = HtmlTranslator::KEEP_START . 'Rakoto' . HtmlTranslator::KEEP_END;
        $out = $this->translator([
            'sous {1} à {2} h' => 'ao anatin\'ny {1} ka hatramin\'ny {2} ora',
            'Bonjour {1}, devis {2}' => 'Salama {1}, tombana {2}',
        ])->translate("<p>sous 24 à 72 h</p><p>Bonjour $name, devis DUO-20260930-CA09-32</p>");

        self::assertSame('<p>ao anatin\'ny 24 ka hatramin\'ny 72 ora</p><p>Salama Rakoto, tombana DUO-20260930-CA09-32</p>', $out);
    }

    public function testKeepMarkersAreRemovedWithoutTranslation(): void
    {
        $name = HtmlTranslator::KEEP_START . 'Rakoto' . HtmlTranslator::KEEP_END;

        self::assertSame(
            '<p title="Rakoto">Bonjour Rakoto</p>',
            $this->translator()->translate("<p title=\"$name\">Bonjour $name</p>")
        );
    }

    public function testAttributesAreTranslatedAndEscaped(): void
    {
        $out = $this->translator(['Votre e-mail' => 'Ny "mailaka"'])
            ->translate('<input placeholder="Votre e-mail" name="email" required>');

        self::assertSame('<input placeholder="Ny &quot;mailaka&quot;" name="email" required>', $out);
    }

    public function testTranslationCannotInjectHtml(): void
    {
        $out = $this->translator(['Bonjour' => '<script>x</script>'])->translate('<p>Bonjour</p>');

        self::assertSame('<p>&lt;script&gt;x&lt;/script&gt;</p>', $out);
    }

    public function testBrokenPlaceholdersFallBackToSource(): void
    {
        $html = '<p>Livrés à <em>Madagascar</em></p>';

        self::assertSame($html, $this->translator(['Livrés à <1>Madagascar</1>' => 'Tsy misy marika'])->translate($html));
    }

    public function testCollectsSourcesAndAnnotates(): void
    {
        $translator = $this->translator();
        $out = $translator->translate('<div><b>Devis prêt</b></div>', true);

        self::assertSame(['Devis prêt'], $translator->sources());
        self::assertSame('<div><b data-i18n="' . HtmlTranslator::hash('Devis prêt') . '">Devis prêt</b></div>', $out);
    }

    public function testPrototypeAttributeAndTextarea(): void
    {
        $translator = $this->translator(['Quantité' => 'Isa', 'Décrivez' => 'Lazao']);
        $prototype = htmlspecialchars('<label>Quantité</label>', \ENT_QUOTES);

        $out = $translator->translate('<div data-prototype="' . $prototype . '"></div><textarea placeholder="Décrivez">Quantité</textarea>');

        self::assertSame(
            '<div data-prototype="' . htmlspecialchars('<label>Isa</label>', \ENT_QUOTES) . '"></div><textarea placeholder="Lazao">Quantité</textarea>',
            $out
        );
    }

    public function testLoneLookupValueIsTranslated(): void
    {
        $tr = static fn (string $value) => HtmlTranslator::KEEP_START . HtmlTranslator::LOOKUP . $value . HtmlTranslator::KEEP_END;
        $translator = $this->translator(['Maritime' => 'An-dranomasina', 'Payée' => 'Voaloa']);

        $out = $translator->translate('<td>' . $tr('Maritime') . '</td><p><b>' . $tr('Payée') . '</b> ' . $tr('Maritime') . '</p>', true);

        self::assertSame(
            '<td data-i18n="' . HtmlTranslator::hash('Maritime') . '">An-dranomasina</td>'
                . '<p data-i18n="' . HtmlTranslator::hash('Payée') . ' ' . HtmlTranslator::hash('Maritime') . '"><b>Voaloa</b> An-dranomasina</p>',
            $out
        );
    }

    public function testRawBlockOnlyClosesOnItsOwnTag(): void
    {
        $html = "<script>x.innerHTML = '<svg></svg><code>a</code><p>Bonjour</p>';</script>";

        self::assertSame($html, $this->translator(['Bonjour' => 'Salama'])->translate($html));
    }

    public function testPlainTextTranslation(): void
    {
        $translator = $this->translator(['Confirmation de votre commande {1}' => 'Fanamafisana ny baikonao {1}']);

        self::assertSame('Fanamafisana ny baikonao CMD-2026-001', $translator->translateText('Confirmation de votre commande CMD-2026-001'));
    }
}
