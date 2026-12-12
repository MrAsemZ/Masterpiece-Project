<?php

namespace App\Services\Assistant;

class PlaceholderAssistantResponder implements AssistantResponder
{
    public function model(): ?string
    {
        return null;
    }

    public function reply(string $question): string
    {
        return 'The assistant is in demo mode. Review approved transactions and their categories in Transactions.';
    }
}
