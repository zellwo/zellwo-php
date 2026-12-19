<?php
declare(strict_types=1);

namespace Zellwo;

final class ApiException extends ZellwoException
{
    public readonly string $detail;

    public function __construct(string $detail, public readonly int $status, public readonly ?string $field = null)
    {
        $this->detail = $detail;
        parent::__construct($detail, $status);
    }
}
