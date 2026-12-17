<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\Bank\Account;
use App\Models\BankCard;
use App\Models\Company;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BankCardForeignAccountTest extends TestCase
{
    #[Test]
    public function api_create_rejects_a_bank_account_from_another_company(): void
    {
        $this->actingAs($this->user, 'api');

        $this->postJson('/api/bank-card', $this->payload($this->foreignAccount()))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('bank_account_id');

        $this->assertDatabaseCount('bank_card', 0);
    }

    #[Test]
    public function api_update_rejects_repointing_a_card_to_another_company(): void
    {
        $this->actingAs($this->user, 'api');
        $own = Account::factory()->create(['company_id' => $this->user->company_id]);
        $cardId = $this->postJson('/api/bank-card', $this->payload($own))->assertCreated()->json('bank_card.id');
        $card = BankCard::query()->findOrFail($cardId);

        $this->putJson('/api/bank-card/'.$card->id, ['bank_account_id' => $this->foreignAccount()->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('bank_account_id');

        $this->assertSame($own->id, $card->fresh()->bank_account_id);
    }

    #[Test]
    public function web_save_rejects_a_bank_account_from_another_company(): void
    {
        $this->post('/bank-card/save', $this->payload($this->foreignAccount()))
            ->assertSessionHasErrors('bank_account_id');

        $this->assertDatabaseCount('bank_card', 0);
    }

    #[Test]
    public function api_create_still_accepts_an_own_bank_account(): void
    {
        $this->actingAs($this->user, 'api');
        $own = Account::factory()->create(['company_id' => $this->user->company_id]);

        $this->postJson('/api/bank-card', $this->payload($own))->assertCreated();
    }

    private function foreignAccount(): Account
    {
        return Account::factory()->create(['company_id' => Company::factory()->create()->id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Account $account): array
    {
        return [
            'bank_account_id' => $account->id,
            'type' => 'debit',
            'network' => 'visa',
            'cardholder_name' => 'Ana Pérez',
            'number' => '4111111111111111',
            'expires_month' => 12,
            'expires_year' => (int) date('Y') + 2,
        ];
    }
}
