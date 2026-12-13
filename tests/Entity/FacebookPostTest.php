<?php

namespace App\Tests\Entity;

use App\Entity\FacebookPost;
use PHPUnit\Framework\TestCase;

final class FacebookPostTest extends TestCase
{
    public function testTitleAndExcerptAreCleanedForDisplay(): void
    {
        $post = (new FacebookPost('1_2'))->setMessage("𝟏𝐞𝐫 𝐕𝐀𝐆𝐔𝐄\n\nWhatsApp : +261 00 00 000 00\nSite web : example.test\n\nDernière commande jeudi.\nMerci.");

        self::assertSame('1er VAGUE', $post->getTitle());
        self::assertSame('Dernière commande jeudi. Merci.', $post->getExcerpt());
    }

    public function testEmptyMessageAndVideoLinks(): void
    {
        $post = (new FacebookPost('1_2'))->setPermalink('https://www.facebook.com/reel/1/');

        self::assertSame('', $post->getTitle());
        self::assertSame('', $post->getExcerpt());
        self::assertTrue($post->isVideo());
        self::assertFalse($post->setPermalink('https://www.facebook.com/1/posts/2')->isVideo());
    }
}
