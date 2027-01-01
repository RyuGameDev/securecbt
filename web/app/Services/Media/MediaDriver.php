<?php

namespace App\Services\Media;

interface MediaDriver
{
    public function store(string $id, string $bytes): ?string;

    public function read(object $media): string;

    public function healthy(): bool;
}
