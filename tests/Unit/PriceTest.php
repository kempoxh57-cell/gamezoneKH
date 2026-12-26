<?php

namespace Tests\Unit;

use App\Models\Game;
use Tests\TestCase;

class PriceTest extends TestCase
{
    public function test_money_is_rounded_in_cents(): void
    {
        $game = new Game(['price' => 5999, 'discount' => 40]);
        $game->setRelation('sale', null);
        $this->assertSame(3599, $game->cost);
        $this->assertSame('$35.99', usd($game->cost));
    }
}
