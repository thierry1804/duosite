<?php

namespace App\Tests\I18n;

use App\I18n\HtmlTranslator;
use PHPUnit\Framework\TestCase;

class CatalogueTest extends TestCase
{
    public function testEveryEntryKeepsItsPlaceholders(): void
    {
        $catalogue = require \dirname(__DIR__, 2) . '/translations/mg.php';
        self::assertNotEmpty($catalogue);

        $broken = [];
        foreach ($catalogue as $source => $translation) {
            if (!HtmlTranslator::placeholdersMatch((string) $source, $translation)) {
                $broken[] = $source;
            }
        }

        self::assertSame([], $broken);
    }

    /** Une clé en double dans deux fichiers masquerait l'une des deux traductions. */
    public function testNoDuplicateKeysAcrossFiles(): void
    {
        $seen = $duplicates = [];
        foreach (glob(\dirname(__DIR__, 2) . '/translations/mg/*.php') as $file) {
            foreach (require $file as $source => $translation) {
                if (isset($seen[$source])) {
                    $duplicates[] = $source;
                }
                $seen[$source] = true;
            }
        }

        self::assertSame([], $duplicates);
    }
}
