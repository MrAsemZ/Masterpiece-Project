<?php

namespace App\Services\Assistant;

interface AssistantResponder
{
    public function model(): ?string;

    public function reply(string $question): string;
}
