<?php

namespace App\Filament\Resources\Fixtures\Pages;

use App\Filament\Resources\Fixtures\FixtureResource;
use App\Services\KnockoutStageService;
use App\Services\TournamentStandingsService;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditFixture extends EditRecord
{
    protected static string $resource = FixtureResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        if ($this->record?->tournament_id) {
            app(TournamentStandingsService::class)->recalculate((int) $this->record->tournament_id);
            app(KnockoutStageService::class)->syncChampionFromFinal($this->record);
        }
    }
}
