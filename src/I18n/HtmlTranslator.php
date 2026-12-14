<?php

namespace App\I18n;

/**
 * Traduit un document HTML déjà rendu, sans le re-sérialiser : seuls les textes
 * reconnus sont remplacés, le reste est recopié octet pour octet.
 *
 * La clé d'un texte est le texte français lui-même, normalisé :
 *   - les balises internes à une phrase deviennent <1>…</1> (ou <1/>) ;
 *   - les nombres, références, e-mails et valeurs marquées |keep deviennent {1}, {2}…
 */
final class HtmlTranslator
{
    public const KEEP_START = "\u{E000}";
    public const KEEP_END = "\u{E001}";
    /** Placé après KEEP_START : la valeur conservée est elle-même à traduire. */
    public const LOOKUP = "\u{E004}";

    private const VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];
    private const INLINE = ['a', 'abbr', 'b', 'br', 'em', 'i', 'kbd', 'mark', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'var'];
    private const ATTRIBUTES = ['placeholder', 'title', 'alt', 'aria-label', 'data-confirm', 'data-label', 'data-title', 'data-bs-title'];

    private const TOKEN = '~(<!--.*?-->|<!\[CDATA\[.*?\]\]>|<![^>]*>|<script\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>.*?</script\s*>|<style\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>.*?</style\s*>|<svg\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>.*?</svg\s*>|<textarea\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>.*?</textarea\s*>|<pre\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>.*?</pre\s*>|<code\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>.*?</code\s*>|</?[a-zA-Z](?:"[^"]*"|\'[^\']*\'|[^\'">])*>)~su';

    private const OPAQUE = '~\x{E000}.*?\x{E001}|[\w.+-]+@[\w-]+\.[\w.-]+\w|https?://\S+|\b[A-Z]{2,}(?:-[A-Z0-9]+)+\b|\d+(?:[ \x{00A0}\x{202F}]\d{3})*(?:[.,]\d+)?~u';

    /** @var callable(string): ?string */
    private $lookup;
    private bool $annotate = false;

    /** @var array<string, true> textes rencontrés, dans l'ordre */
    private array $sources = [];

    /** @param callable(string): ?string $lookup traduction d'une clé, null si absente */
    public function __construct(callable $lookup)
    {
        $this->lookup = $lookup;
    }

    /**
     * @param bool $annotate ajoute data-i18n="clé…" sur les éléments, pour la correction au clic
     */
    public function translate(string $html, bool $annotate = false): string
    {
        $this->annotate = $annotate;
        $root = $this->parse($html);

        return $this->renderChildren($root);
    }

    /** Traduit un texte sans balise (objet d'e-mail, chaîne JavaScript…). */
    public function translateText(string $text): string
    {
        $opaque = [];
        $key = $this->normalizeText($text, $opaque);
        $key = trim($key);
        if (!$this->hasLetters($key)) {
            return $this->strip($this->resolveLookups($text, null));
        }
        $this->sources[$key] = true;
        $translated = $this->find($key);

        return null === $translated ? $this->strip($text) : $this->restore($translated, $opaque, [], null);
    }

    /** @return list<string> clés rencontrées depuis la création */
    public function sources(): array
    {
        return array_map('strval', array_keys($this->sources));
    }

    public static function hash(string $source): string
    {
        return substr(sha1($source), 0, 16);
    }

    /** Vrai si la traduction reprend exactement les repères de la source. */
    public static function placeholdersMatch(string $source, string $translation): bool
    {
        $extract = static function (string $value): array {
            preg_match_all('~\{\d+\}|</?\d+/?>~', $value, $found);
            $list = $found[0];
            sort($list);

            return $list;
        };

        return $extract($source) === $extract($translation);
    }

    public function strip(string $html): string
    {
        return str_replace([self::KEEP_START, self::KEEP_END, self::LOOKUP], '', $html);
    }

    // ---- Arbre ----

    private function parse(string $html): \stdClass
    {
        $root = $this->node('', '');
        $stack = [$root];
        $parts = preg_split(self::TOKEN, $html, -1, \PREG_SPLIT_DELIM_CAPTURE);
        if (false === $parts) {
            $root->children[] = $html;

            return $root;
        }

        foreach ($parts as $index => $part) {
            if ('' === $part) {
                continue;
            }
            $top = $stack[\count($stack) - 1];
            if (0 === $index % 2) {
                $top->children[] = $part;
                continue;
            }
            if (str_starts_with($part, '<!')) {
                $top->children[] = $this->node('!', $part);
                continue;
            }
            preg_match('~^</?([a-zA-Z][^\s/>]*)~', $part, $m);
            $tag = strtolower($m[1]);

            if (str_starts_with($part, '</')) {
                for ($i = \count($stack) - 1; $i > 0; --$i) {
                    if ($stack[$i]->tag === $tag) {
                        $stack[$i]->close = $part;
                        array_splice($stack, $i);
                        continue 2;
                    }
                }
                $top->children[] = $this->node('!', $part);
                continue;
            }

            $element = $this->node($tag, $part);
            $top->children[] = $element;
            $isRawBlock = preg_match('~^<(script|style|svg|textarea|pre|code)\b.*</\1\s*>$~si', $part);
            if (!$isRawBlock && !\in_array($tag, self::VOID, true) && !str_ends_with($part, '/>')) {
                $stack[] = $element;
            }
        }

        return $root;
    }

    private function node(string $tag, string $open): \stdClass
    {
        return (object) ['tag' => $tag, 'open' => $open, 'close' => '', 'children' => [], 'keys' => []];
    }

    // ---- Rendu ----

    private function renderElement(\stdClass $element): string
    {
        if ('!' === $element->tag) {
            return $element->open;
        }
        if ($this->isOpaque($element)) {
            return $this->strip($this->raw($element));
        }
        $inner = $this->renderChildren($element);

        return $this->openTag($element) . $inner . $element->close;
    }

    private function renderChildren(\stdClass $element): string
    {
        if ($this->isSentence($element)) {
            return $this->renderSentence($element);
        }

        $out = '';
        foreach ($element->children as $child) {
            $out .= \is_string($child) ? $this->renderText($child, $element) : $this->renderElement($child);
        }

        return $out;
    }

    private function renderText(string $text, \stdClass $owner): string
    {
        if (!$this->hasLetters($text)) {
            return $this->strip($this->resolveLookups($text, \ENT_NOQUOTES, $owner));
        }
        $opaque = [];
        $key = trim($this->normalizeText($text, $opaque));
        if (!$this->hasLetters($key)) {
            return $this->strip($this->resolveLookups($text, \ENT_NOQUOTES, $owner));
        }
        $this->record($key, $owner);
        $translated = $this->find($key);
        if (null === $translated) {
            return $this->strip($text);
        }

        return $this->pad($text, $this->restore($translated, $opaque, [], \ENT_NOQUOTES));
    }

    private function renderSentence(\stdClass $element): string
    {
        $children = $element->children;
        $head = $tail = [];
        while ($children && $this->isMargin($children[0])) {
            $head[] = array_shift($children);
        }
        while ($children && $this->isMargin($children[\count($children) - 1])) {
            array_unshift($tail, array_pop($children));
        }

        $opaque = $tags = [];
        $key = trim($this->normalizeNodes($children, $opaque, $tags));
        $middle = implode('', array_map(fn ($c) => \is_string($c) ? $c : $this->raw($c), $children));

        if ($this->hasLetters($key)) {
            $this->record($key, $element);
            $translated = $this->find($key);
            if (null !== $translated) {
                $middle = $this->pad($middle, $this->restore($translated, $opaque, $tags, \ENT_NOQUOTES));
            }
        } else {
            $middle = $this->resolveLookups($middle, \ENT_NOQUOTES, $element);
        }

        // Les attributs des éléments repris dans la phrase restent à traduire
        $middle = preg_replace_callback(
            '~<[a-zA-Z](?:"[^"]*"|\'[^\']*\'|[^\'">])*>~u',
            fn (array $m) => $this->translateAttributes($m[0], $element),
            $middle
        );

        $render = fn ($c) => \is_string($c) ? $c : $this->renderElement($c);

        return $this->strip(implode('', array_map($render, $head)) . $middle . implode('', array_map($render, $tail)));
    }

    /** Une phrase : du texte direct mêlé seulement à des balises en ligne. */
    private function isSentence(\stdClass $element): bool
    {
        $hasText = $hasElement = false;
        foreach ($element->children as $child) {
            if (\is_string($child)) {
                $hasText = $hasText || $this->hasLetters($child) || str_contains($child, self::KEEP_START);
                continue;
            }
            if ('!' === $child->tag) {
                continue;
            }
            if (!$this->isInline($child)) {
                return false;
            }
            $hasElement = true;
        }

        return $hasText && $hasElement;
    }

    private function isInline(\stdClass $element): bool
    {
        if (!\in_array($element->tag, self::INLINE, true)) {
            return false;
        }
        foreach ($element->children as $child) {
            if (!\is_string($child) && '!' !== $child->tag && !$this->isInline($child)) {
                return false;
            }
        }

        return true;
    }

    /** Bord de phrase sans texte : blanc, icône, saut de ligne, commentaire. */
    private function isMargin(string|\stdClass $node): bool
    {
        if (\is_string($node)) {
            return '' === trim($node);
        }
        if ('!' === $node->tag) {
            return true;
        }
        if ($this->isOpaque($node)) {
            return false;
        }
        foreach ($node->children as $child) {
            if (!$this->isMargin($child)) {
                return false;
            }
        }

        return true;
    }

    private function isOpaque(\stdClass $element): bool
    {
        return (bool) preg_match('~\stranslate\s*=\s*(["\'])no\1~i', $element->open);
    }

    private function raw(\stdClass $element): string
    {
        $out = $element->open;
        foreach ($element->children as $child) {
            $out .= \is_string($child) ? $child : $this->raw($child);
        }

        return $out . $element->close;
    }

    // ---- Clés ----

    private function normalizeText(string $text, array &$opaque): string
    {
        $text = html_entity_decode($text, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $text = preg_replace_callback(self::OPAQUE, function (array $m) use (&$opaque): string {
            $opaque[] = str_replace([self::KEEP_START, self::KEEP_END], '', $m[0]);

            return "\u{E002}" . (\count($opaque) - 1) . "\u{E003}";
        }, $text) ?? $text;
        $text = preg_replace('~[\s\x{00A0}\x{202F}]+~u', ' ', $text) ?? $text;
        $text = str_replace('’', "'", $text);

        return preg_replace_callback('~\x{E002}(\d+)\x{E003}~u', static fn (array $m) => '{' . ($m[1] + 1) . '}', $text) ?? $text;
    }

    private function normalizeNodes(array $nodes, array &$opaque, array &$tags): string
    {
        $out = '';
        foreach ($nodes as $node) {
            if (\is_string($node)) {
                $out .= $this->normalizeText($node, $opaque);
                continue;
            }
            if ('!' === $node->tag) {
                continue;
            }
            if ($this->isOpaque($node)) {
                $opaque[] = $this->strip($this->raw($node));
                $out .= '{' . \count($opaque) . '}';
                continue;
            }
            $tags[] = $node;
            $n = \count($tags);
            if ($this->isMargin($node)) {
                $out .= "<$n/>";
                continue;
            }
            $out .= "<$n>" . $this->normalizeNodes($node->children, $opaque, $tags) . "</$n>";
        }

        return preg_replace('~ {2,}~', ' ', $out) ?? $out;
    }

    /**
     * @param list<string>    $opaque
     * @param list<\stdClass> $tags
     * @param int|null        $escape drapeaux htmlspecialchars, null pour du texte brut
     */
    private function restore(string $translation, array $opaque, array $tags, ?int $escape): string
    {
        $parts = preg_split('~(\{\d+\}|</?\d+/?>)~', $translation, -1, \PREG_SPLIT_DELIM_CAPTURE);
        $out = '';
        foreach ($parts as $i => $part) {
            if (0 === $i % 2) {
                $out .= null === $escape ? $part : htmlspecialchars($part, $escape | \ENT_SUBSTITUTE, 'UTF-8');
                continue;
            }
            $n = (int) trim($part, '{}<>/') - 1;
            if ('{' === $part[0]) {
                $value = $opaque[$n] ?? '';
                if (str_starts_with($value, self::LOOKUP)) {
                    $value = substr($value, \strlen(self::LOOKUP));
                    $this->sources[$value] = true;
                    $value = ($this->lookup)($value) ?? $value;
                }
                // Une valeur opaque venant du texte est décodée : on la ré-échappe, sauf si c'est un élément
                $out .= null === $escape || str_starts_with($value, '<') ? $value : htmlspecialchars($value, $escape, 'UTF-8');
                continue;
            }
            if (!isset($tags[$n])) {
                continue;
            }
            if (str_ends_with($part, '/>')) {
                $out .= $this->raw($tags[$n]);
            } else {
                $out .= str_starts_with($part, '</') ? $tags[$n]->close : $tags[$n]->open;
            }
        }

        return $this->strip($out);
    }

    /** Valeurs |tr sans autre texte autour : il n'y a pas de phrase, chacune est traduite seule. */
    private function resolveLookups(string $text, ?int $escape, ?\stdClass $owner = null): string
    {
        return preg_replace_callback(
            '~\x{E000}\x{E004}(.*?)\x{E001}~su',
            function (array $m) use ($escape, $owner): string {
                $value = html_entity_decode($m[1], \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
                $key = str_replace('’', "'", trim($value));
                if (!$this->hasLetters($key)) {
                    return $m[1];
                }
                $this->sources[$key] = true;
                if (null !== $owner) {
                    $owner->keys[$key] = true;
                }
                $translated = $this->find($key);
                if (null === $translated) {
                    return $m[1];
                }

                return $this->pad($value, null === $escape ? $translated : htmlspecialchars($translated, $escape | \ENT_SUBSTITUTE, 'UTF-8'));
            },
            $text
        ) ?? $text;
    }

    private function find(string $key): ?string
    {
        $translated = ($this->lookup)($key);

        return null !== $translated && '' !== $translated && self::placeholdersMatch($key, $translated) ? $translated : null;
    }

    private function record(string $key, \stdClass $owner): void
    {
        $this->sources[$key] = true;
        $owner->keys[$key] = true;
    }

    private function pad(string $original, string $replacement): string
    {
        preg_match('~^\s*~u', $original, $before);
        preg_match('~\s*$~u', $original, $after);

        return ($before[0] ?? '') . $replacement . ($after[0] ?? '');
    }

    private function hasLetters(string $value): bool
    {
        $value = preg_replace('~\x{E000}.*?\x{E001}|&[a-zA-Z#0-9]+;|\{\d+\}|</?\d+/?>~u', '', $value) ?? $value;

        return (bool) preg_match('~\p{L}~u', $value);
    }

    // ---- Attributs ----

    private function openTag(\stdClass $element): string
    {
        if ('' === $element->tag) {
            return '';
        }
        $open = $this->translateAttributes($element->open, $element);
        if ($this->annotate && $element->keys) {
            $hashes = implode(' ', array_map(static fn ($k) => self::hash((string) $k), array_keys($element->keys)));
            $open = preg_replace('~\s*(/?)>$~', ' data-i18n="' . $hashes . '"$1>', $open, 1);
        }

        return $open;
    }

    private function translateAttributes(string $open, \stdClass $owner): string
    {
        // Bloc brut (textarea, script…) : seuls les attributs d'un textarea sont traduits
        if (preg_match('~^(<(?:script|style|svg|textarea|pre|code)\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>)(.+)$~si', $open, $m)) {
            return 0 === stripos($m[1], '<textarea') ? $this->translateTag($m[1], $owner) . $m[2] : $open;
        }

        return $this->translateTag($open, $owner);
    }

    private function translateTag(string $open, \stdClass $owner): string
    {
        $names = self::ATTRIBUTES;
        if (preg_match('~^<input\b[^>]*\stype\s*=\s*["\'](?:submit|button|reset)["\']~i', $open)) {
            $names[] = 'value';
        }
        if (preg_match('~^<meta\b[^>]*\s(?:name|property)\s*=\s*["\'](?:description|keywords|og:title|og:description)["\']~i', $open)) {
            $names[] = 'content';
        }
        $names[] = 'data-prototype';

        return preg_replace_callback(
            '~(\s)([a-zA-Z_:][-\w:.]*)(\s*=\s*)("[^"]*"|\'[^\']*\')~u',
            function (array $m) use ($names, $owner): string {
                $name = strtolower($m[2]);
                if (!\in_array($name, $names, true)) {
                    return $m[0];
                }
                $quote = $m[4][0];
                $value = substr($m[4], 1, -1);

                if ('data-prototype' === $name) {
                    $prototype = html_entity_decode($value, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
                    $annotate = $this->annotate;
                    $this->annotate = false;
                    $translated = $this->renderChildren($this->parse($prototype));
                    $this->annotate = $annotate;

                    return $m[1] . $m[2] . $m[3] . $quote . htmlspecialchars($translated, \ENT_QUOTES, 'UTF-8') . $quote;
                }

                if (!$this->hasLetters($value)) {
                    return $m[1] . $m[2] . $m[3] . $quote . $this->strip($this->resolveLookups($value, \ENT_QUOTES, $owner)) . $quote;
                }
                $opaque = [];
                $key = trim($this->normalizeText($value, $opaque));
                if (!$this->hasLetters($key)) {
                    return $m[1] . $m[2] . $m[3] . $quote . $this->strip($this->resolveLookups($value, \ENT_QUOTES, $owner)) . $quote;
                }
                $this->record($key, $owner);
                $translated = $this->find($key);
                $value = null === $translated ? $this->strip($value) : $this->restore($translated, $opaque, [], \ENT_QUOTES);

                return $m[1] . $m[2] . $m[3] . $quote . $value . $quote;
            },
            $open
        ) ?? $open;
    }
}
