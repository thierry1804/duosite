<?php

namespace App\Tracking;

use App\Entity\QuoteStatusHistory;

/**
 * Transforme l'historique technique d'un devis en étapes lisibles pour le client.
 */
final class StatusHistoryFormatter
{
    private const MONTHS = [
        1 => 'janvier',
        2 => 'février',
        3 => 'mars',
        4 => 'avril',
        5 => 'mai',
        6 => 'juin',
        7 => 'juillet',
        8 => 'août',
        9 => 'septembre',
        10 => 'octobre',
        11 => 'novembre',
        12 => 'décembre',
    ];

    private const CAPTIONS = [
        'Demande enregistrée' => 'Demande',
        'Paiement confirmé' => 'Paiement',
        'Demande prise en charge' => 'Prise en charge',
        'Offre envoyée' => 'Offre envoyée',
        'Offre acceptée' => 'Acceptée',
        'Offre refusée' => 'Refusée',
        'Offre préparée' => 'Offre prête',
        'Commande confirmée' => 'Commande',
        'Expédiée' => 'Expédiée',
        'Livrée' => 'Livrée',
        'Annulée' => 'Annulée',
        'Demande refusée' => 'Refusée',
        'Mise à jour' => 'Mise à jour',
    ];

    private const SHORT_MONTHS = [
        1 => 'janv.',
        2 => 'févr.',
        3 => 'mars',
        4 => 'avr.',
        5 => 'mai',
        6 => 'juin',
        7 => 'juil.',
        8 => 'août',
        9 => 'sept.',
        10 => 'oct.',
        11 => 'nov.',
        12 => 'déc.',
    ];

    /**
     * @param list<QuoteStatusHistory> $entries du plus ancien au plus récent
     * @return list<array{label: string, events: list<array<string, mixed>>}>
     */
    public function forClient(array $entries): array
    {
        $grouped = [];
        foreach ($entries as $entry) {
            $event = $this->event($entry);
            if ($event === null) {
                continue;
            }
            $day = $entry->getCreatedAt()->format('Y-m-d');
            $grouped[$day][] = $event;
        }

        $days = [];
        foreach (array_reverse($grouped, true) as $day => $events) {
            $date = new \DateTimeImmutable($day);
            $month = (int) $date->format('n');
            $days[] = [
                'label' => (int) $date->format('j').' '.self::MONTHS[$month].' '.$date->format('Y'),
                'short' => (int) $date->format('j').' '.self::SHORT_MONTHS[$month],
                'events' => array_reverse($events),
            ];
        }

        return $days;
    }

    /**
     * Parcours chronologique, de la demande jusqu'à la dernière étape.
     *
     * @param list<QuoteStatusHistory> $entries
     * @return array{stops: list<array<string, mixed>>, order: ?array<string, mixed>, payment: ?string, note: ?string}
     */
    public function track(array $entries): array
    {
        $stops = [];
        foreach ($entries as $entry) {
            $event = $this->event($entry);
            if ($event === null) {
                continue;
            }
            $date = $entry->getCreatedAt();
            $event['day'] = (int) $date->format('j').' '.self::SHORT_MONTHS[(int) $date->format('n')];
            $event['caption'] = self::CAPTIONS[$event['title']] ?? $event['title'];
            $stops[] = $event;
        }

        $order = null;
        $payment = null;
        $note = null;
        foreach ($stops as $stop) {
            if ($stop['kept'] !== [] || $stop['removed'] !== [] || $stop['total'] !== null) {
                $order = $stop;
            }
            if ($stop['mark'] === 'receipt' && $stop['detail']) {
                $payment = preg_replace('/^Référence\s+/u', '', $stop['detail']) ?: $stop['detail'];
            } elseif ($stop['detail']) {
                $note = $stop['detail'];
            }
        }

        return [
            'stops' => $stops,
            'order' => $order,
            'payment' => $payment,
            'note' => $note,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function event(QuoteStatusHistory $entry): ?array
    {
        $comment = $entry->getComment();
        $title = $this->title($entry->getOldStatus(), $entry->getNewStatus(), $comment);
        if ($title === null) {
            return null;
        }

        $kept = [];
        $removed = [];
        $total = null;
        $detail = null;

        if ($title === 'Paiement confirmé') {
            $detail = $this->paymentReference($comment);
        } elseif ($title === 'Offre acceptée') {
            $parsed = $this->acceptance($comment);
            $kept = $parsed['kept'];
            $removed = $parsed['removed'];
            $total = $parsed['total'];
        } elseif (!$this->isBoilerplate($comment)) {
            $detail = $this->clean($comment);
        }

        $face = $this->face($title);

        return [
            'time' => $entry->getCreatedAt()->format('H:i'),
            'title' => $title,
            'mark' => $face['mark'],
            'tone' => $face['tone'],
            'detail' => $detail !== '' ? $detail : null,
            'kept' => $kept,
            'removed' => $removed,
            'total' => $total,
        ];
    }

    /**
     * @return array{mark: string, tone: string}
     */
    private function face(string $title): array
    {
        return match ($title) {
            'Offre acceptée', 'Commande confirmée', 'Livrée' => ['mark' => 'check', 'tone' => 'ok'],
            'Paiement confirmé' => ['mark' => 'receipt', 'tone' => 'ok'],
            'Offre envoyée', 'Offre préparée' => ['mark' => 'file', 'tone' => ''],
            'Demande prise en charge' => ['mark' => 'clipboard', 'tone' => ''],
            'Demande enregistrée' => ['mark' => 'inbox', 'tone' => ''],
            'Expédiée' => ['mark' => 'ship', 'tone' => ''],
            'Offre refusée', 'Demande refusée', 'Annulée' => ['mark' => 'stop', 'tone' => 'stop'],
            default => ['mark' => 'pen', 'tone' => ''],
        };
    }

    private function title(string $old, string $new, ?string $comment): ?string
    {
        if ($new === 'viewed') {
            return null;
        }
        if ($old === $new) {
            if ($this->isPayment($comment)) {
                return 'Paiement confirmé';
            }
            if ($this->isBoilerplate($comment)) {
                return null;
            }

            return 'Mise à jour';
        }

        return match ($new) {
            'pending' => 'Demande enregistrée',
            'in_progress' => 'Demande prise en charge',
            'waiting_customer' => 'Offre envoyée',
            'accepted' => 'Offre acceptée',
            'declined' => 'Offre refusée',
            'completed' => 'Offre préparée',
            'converted' => 'Commande confirmée',
            'shipped' => 'Expédiée',
            'delivered' => 'Livrée',
            'canceled' => 'Annulée',
            'rejected' => 'Demande refusée',
            'expired' => 'Offre expirée',
            default => 'Mise à jour',
        };
    }

    private function isPayment(?string $comment): bool
    {
        $text = mb_strtolower((string) $comment);

        return str_contains($text, 'paiement confirm') || str_contains($text, 'paiement des frais');
    }

    private function isBoilerplate(?string $comment): bool
    {
        $text = mb_strtolower(trim((string) $comment));
        if ($text === '') {
            return true;
        }
        foreach ([
            'devis créé',
            'devis pris en charge',
            'offre envoyée',
            'offre acceptée par le client',
            'paiement confirm',
            'paiement des frais',
        ] as $prefix) {
            if (str_starts_with($text, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function paymentReference(?string $comment): ?string
    {
        if ($comment !== null && preg_match('/r[ée]f[ée]rence\s*:?\s*([A-Za-z0-9.]+)/u', $comment, $match)) {
            return 'Référence '.$match[1];
        }

        return null;
    }

    /**
     * @return array{kept: list<array{name: string, qty: ?string, price: ?string}>, removed: list<string>, total: ?string}
     */
    private function acceptance(?string $comment): array
    {
        $comment = (string) $comment;
        $keptRaw = $this->section($comment, 'Lignes retenues :', ['. Lignes retirées', '. Total']);
        $removedRaw = $this->section($comment, 'Lignes retirées :', ['. Total']);
        $total = null;
        if (preg_match('/Total\s*:\s*([0-9][0-9\s.,]*\s*RMB)/u', $comment, $match)) {
            $total = $this->formatMoney($match[1]);
        }

        return [
            'kept' => $keptRaw === null ? [] : $this->parseKept($keptRaw),
            'removed' => $removedRaw === null ? [] : $this->parseRemoved($removedRaw),
            'total' => $total,
        ];
    }

    private function section(string $comment, string $start, array $ends): ?string
    {
        $from = mb_stripos($comment, $start);
        if ($from === false) {
            return null;
        }
        $rest = mb_substr($comment, $from + mb_strlen($start));
        $cut = mb_strlen($rest);
        foreach ($ends as $end) {
            $pos = mb_stripos($rest, $end);
            if ($pos !== false && $pos < $cut) {
                $cut = $pos;
            }
        }

        $text = trim(mb_substr($rest, 0, $cut));

        return $text === '' ? null : $text;
    }

    /**
     * @return list<array{name: string, qty: ?string, price: ?string}>
     */
    private function parseKept(string $chunk): array
    {
        $rows = [];
        foreach ($this->splitItems($chunk) as $item) {
            $item = $this->stripUrl($item);
            if (preg_match('/^(.*?)\s+×\s+(\d+)\s+\(([^)]+)\)\s*$/u', $item, $match)) {
                $name = $this->shortName($match[1]);
                if ($name === '') {
                    continue;
                }
                $rows[] = [
                    'name' => $name,
                    'qty' => $match[2],
                    'price' => $this->formatMoney($match[3]),
                ];
                continue;
            }
            $name = $this->shortName($item);
            if ($name !== '') {
                $rows[] = ['name' => $name, 'qty' => null, 'price' => null];
            }
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function parseRemoved(string $chunk): array
    {
        $names = [];
        foreach ($this->splitItems($chunk) as $item) {
            $name = $this->shortName($this->stripUrl($item));
            if ($name !== '') {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * @return list<string>
     */
    private function splitItems(string $chunk): array
    {
        $parts = preg_split('/\s*;\s*/u', trim($chunk, " \t.")) ?: [];

        return array_values(array_filter(array_map('trim', $parts), static fn (string $part): bool => $part !== ''));
    }

    private function stripUrl(string $text): string
    {
        $text = preg_replace('#https?://\S+#u', '', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    private function shortName(string $label): string
    {
        $label = str_replace(['…', '...'], '', $label);
        $label = trim(preg_replace('/\s+/u', ' ', $label) ?? $label);
        $parts = preg_split('/\s+—\s+/u', $label) ?: [$label];
        $name = trim((string) end($parts), " \t.");

        return $name;
    }

    private function formatMoney(string $raw): string
    {
        $number = trim(str_ireplace('RMB', '', $raw));
        $number = str_replace([' ', ','], ['', '.'], $number);
        if (!is_numeric($number)) {
            return trim($raw);
        }
        $value = (float) $number;
        $decimals = abs($value - round($value)) < 0.001 ? 0 : 2;

        return number_format($value, $decimals, ',', ' ').' RMB';
    }

    private function clean(?string $comment): ?string
    {
        $text = trim((string) $comment);

        return $text === '' ? null : $text;
    }
}
