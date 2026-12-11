<?php

namespace App\Service;

use App\Entity\Quote;
use App\Repository\QuoteRepository;
use App\Repository\QuoteSettingsRepository;

class QuoteFeeCalculator
{
    /** Articles gratuits cumulés sur le compte, toutes demandes confondues. */
    public const FREE_ITEMS_LIMIT = 2;

    private QuoteSettingsRepository $settingsRepository;
    private QuoteRepository $quoteRepository;

    /** Cache des paramètres pour éviter une requête par devis (même requête). */
    private ?\App\Entity\QuoteSettings $cachedSettings = null;

    public function __construct(
        QuoteSettingsRepository $settingsRepository,
        QuoteRepository $quoteRepository
    ) {
        $this->settingsRepository = $settingsRepository;
        $this->quoteRepository = $quoteRepository;
    }

    /**
     * Frais de cette demande.
     * Les 2 premiers articles du compte sont gratuits. $priorItemCount = articles
     * des devis déjà enregistrés avant celui-ci. Si null, le total est lu en base.
     *
     * @return array{
     *     totalFee: int,
     *     itemCount: int,
     *     freeItems: int,
     *     paidItems: int,
     *     itemPrice: int,
     *     priorItemCount: int,
     *     freeItemsLimit: int,
     *     freeRemaining: int,
     *     isFirstQuote: bool,
     *     paymentRequired: bool
     * }
     */
    public function calculateFee(Quote $quote, ?int $priorItemCount = null): array
    {
        if ($priorItemCount === null) {
            $priorItemCount = $this->quoteRepository->sumPriorItemCount($quote);
        }

        $details = $this->feeForCounts(count($quote->getItems()), $priorItemCount);

        if ($details['paidItems'] === 0) {
            if ($quote->getPaymentStatus() !== 'completed') {
                $quote->setPaymentStatus('not_required');
            }
        } elseif ($quote->getPaymentStatus() !== 'completed') {
            $quote->setPaymentStatus('pending');
        }

        $details['paymentRequired'] = $details['paidItems'] > 0 && $quote->getPaymentStatus() !== 'completed';

        return $details;
    }

    /**
     * @return array{
     *     totalFee: int,
     *     itemCount: int,
     *     freeItems: int,
     *     paidItems: int,
     *     itemPrice: int,
     *     priorItemCount: int,
     *     freeItemsLimit: int,
     *     freeRemaining: int,
     *     isFirstQuote: bool,
     *     paymentRequired: bool
     * }
     */
    public function feeForCounts(int $itemCount, int $priorItemCount): array
    {
        if ($this->cachedSettings === null) {
            $this->cachedSettings = $this->settingsRepository->getSettings();
        }
        $settings = $this->cachedSettings;
        $freeItemsLimit = self::FREE_ITEMS_LIMIT;
        $itemPrice = $settings ? $settings->getItemPrice() : 2000;
        $priorItemCount = max(0, $priorItemCount);
        $freeRemaining = max(0, $freeItemsLimit - $priorItemCount);
        $freeItems = min($itemCount, $freeRemaining);
        $paidItems = $itemCount - $freeItems;

        return [
            'totalFee' => $paidItems * $itemPrice,
            'itemCount' => $itemCount,
            'freeItems' => $freeItems,
            'paidItems' => $paidItems,
            'itemPrice' => $itemPrice,
            'priorItemCount' => $priorItemCount,
            'freeItemsLimit' => $freeItemsLimit,
            'freeRemaining' => $freeRemaining,
            'isFirstQuote' => $priorItemCount === 0,
            'paymentRequired' => $paidItems > 0,
        ];
    }
}
