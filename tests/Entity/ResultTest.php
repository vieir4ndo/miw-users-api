<?php

namespace App\Tests\Entity;

use App\Entity\Result;
use App\Entity\User;
use DateTime;
use PHPUnit\Framework\TestCase;

class ResultTest extends TestCase
{
    public function testConstants(): void
    {
        $this->assertSame('result', Result::RESULT_ATTR);
        $this->assertSame('time', Result::TIME_ATTR);
        $this->assertSame('user_id', Result::USER_ATTR);
    }

    public function testSetAndGetResult(): void
    {
        $result = new Result();
        $result->setResult(10);
        $this->assertSame(10, $result->getResult());
    }

    public function testSetAndGetTime(): void
    {
        $time = new DateTime('2020-01-01 00:00:00');
        $result = new Result();
        $result->setTime($time);
        $this->assertEquals($time, $result->getTime());
    }

    public function testSetUserAndGetUserId(): void
    {
        $userMock = $this->createStub(User::class);
        $userMock->method('getId')->willReturn(42);

        $result = new Result();
        $result->setUser($userMock);
        $this->assertSame(42, $result->getUserId());
    }

    public function testGetsWithoutAnyDataReturnsNull(): void
    {
        $result = new Result();

        $this->assertSame(null, $result->getId());
        $this->assertSame(null, $result->getTime());
        $this->assertSame(null, $result->getResult());
        $this->assertSame(null, $result->getUserId());
    }
}
