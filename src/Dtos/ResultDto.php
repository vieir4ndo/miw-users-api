<?php

namespace App\Dtos;

use App\Entity\Result;

class ResultDto {
    public int $id;
    public int $result;
    public string $time;
    public ?int $userId;

    public function __construct(Result $result) {
        $this->id = $result->getId();
        $this->result = $result->getResult();
        $this->time = $result->getTime()->format(DATE_ATOM);
        $this->userId = $result->getUserId() ?? null;
    }

    public static function createFromResultArray($results): array {
        $dtos = [];
        foreach ($results as $result) {
            $dtos[] = new ResultDto($result);
        }
        return $dtos;
    }
}
