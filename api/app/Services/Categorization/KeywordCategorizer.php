<?php

namespace App\Services\Categorization;

use App\Models\Category;
use Illuminate\Support\Collection;

class KeywordCategorizer implements Categorizer
{
    private const KEYWORDS = [
        'Income tax payment' => ['irs', 'estimated tax', 'income tax payment'],
        "Owner's draw" => ['owner draw', 'owner withdrawal', "owner's draw", "owner's withdrawal"],
        'Bank & processing fees' => ['processing fee', 'bank fee', 'service fee'],
        'Service income' => ['client payment', 'invoice payment', 'consulting payment', 'payment for consulting'],
        'Other business income' => ['payment received', 'royalty'],
        'Software & subscriptions' => ['adobe', 'github', 'microsoft 365', 'software subscription', 'software renewal'],
        'Advertising' => ['google ads', 'meta ads', 'advertising'],
        'Contract labor' => ['upwork', 'contractor', 'freelance labor'],
        'Office expense' => ['office depot', 'office supplies', 'staples'],
        'Rent / lease' => ['office rent', 'lease payment', 'coworking'],
        'Travel' => ['hotel', 'airline', 'flight', 'airbnb'],
        'Meals' => ['starbucks', 'coffee', 'restaurant', 'cafe'],
        'Insurance' => ['insurance', 'premium payment'],
        'Utilities' => ['electricity', 'internet service', 'water bill'],
        'Supplies' => ['materials', 'supplies', 'packaging'],
        'Education & training' => ['training', 'coursera', 'udemy', 'workshop'],
        'Professional services' => ['legal fees', 'accounting fees', 'bookkeeper'],
        'Vehicle expense' => ['fuel', 'gas station', 'parking', 'toll'],
    ];

    private ?Collection $categories = null;

    public function suggest(string $description, ?string $merchant, ?int $amountCents = null): array
    {
        $text = mb_strtolower($description.' '.($merchant ?? ''));
        if (preg_match('/\b(?:settlements?|payouts?|refunds?|refunded|reimburse(?:d|ments?)?|charge[- ]?backs?|transfers?|repayments?|credit card payment|owner contribution|personal|capital equipment|coffee (?:machine|maker))\b/u', $text)) {
            return $this->manualReview();
        }

        $this->categories ??= Category::query()->whereNull('user_id')->where('is_active', true)->pluck('id', 'name');
        $result = ['source' => 'rule', 'ai_model' => 'keyword-rules'];

        foreach (self::KEYWORDS as $category => $keywords) {
            foreach ($keywords as $keyword) {
                if ($this->categories->has($category) && preg_match('/\b'.preg_quote($keyword, '/').'\b/u', $text)) {
                    // Direction disambiguates a client receipt from paying a consultant or a vendor credit.
                    // Leave inconsistent matches for the customer instead of suggesting them for bulk approval.
                    $income = in_array($category, ['Service income', 'Other business income'], true);
                    if (($amountCents !== null && $income !== ($amountCents > 0))
                        || ($keyword === 'payment for consulting' && $amountCents === null)) {
                        return $this->manualReview();
                    }
                    return $result + [
                        'suggested_category_id' => (int) $this->categories->get($category),
                        'confidence' => 90,
                        'reason' => "Matched keyword: {$keyword}.",
                    ];
                }
            }
        }

        return $result + ['suggested_category_id' => null, 'confidence' => 0, 'reason' => 'No category rule matched.'];
    }

    private function manualReview(): array
    {
        return [
            'source' => 'rule', 'ai_model' => 'manual-review', 'suggested_category_id' => null,
            'confidence' => 0, 'reason' => 'Check the purpose of this payment before choosing a category.',
        ];
    }
}
