<?php

namespace App\Services\Assistant;

interface AssistantResponder
{
    public function reply(string $question): string;
}
