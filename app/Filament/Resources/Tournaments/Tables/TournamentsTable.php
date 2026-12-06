<?php

namespace App\Filament\Resources\Tournaments\Tables;

use App\Models\Tournament;
use App\Services\KnockoutStageService;
use App\Services\TournamentStandingsService;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use InvalidArgumentException;

class TournamentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Name')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'upcoming' => 'warning',
                        'running' => 'success',
                        'completed' => 'gray',
                        default => 'primary',
                    }),

                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),

                TextColumn::make('total_matches')
                    ->label('Total Matches')
                    ->numeric()
                    ->sortable(),

                TextColumn::make('completed_matches')
                    ->label('Completed Matches')
                    ->numeric()
                    ->sortable(),

                TextColumn::make('champion.name')
                    ->label('Champion')
                    ->badge()
                    ->color('success')
                    ->placeholder('TBD')
                    ->sortable(),

                TextColumn::make('runnerUp.name')
                    ->label('Runner Up')
                    ->placeholder('TBD')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('Created At')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label('Updated At')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),

                Action::make('recalculate_standings')
                    ->label('Recalc NRR')
                    ->icon('heroicon-m-arrow-path')
                    ->color('gray')
                    ->action(function (Tournament $record): void {
                        app(TournamentStandingsService::class)->recalculate($record->id);

                        Notification::make()
                            ->title("{$record->name} — পয়েন্ট টেবিল ও NRR আপডেট করা হয়েছে!")
                            ->success()
                            ->send();
                    }),

                Action::make('generate_semi_finals')
                    ->label('Semi-Finals')
                    ->icon('heroicon-m-trophy')
                    ->color('info')
                    ->modalHeading(fn (Tournament $record) => "{$record->name} — সেমি-ফাইনাল সেটআপ")
                    ->modalDescription('টপ-৪ স্ট্যান্ডিংস থেকে অটো জেনারেট করুন অথবা ম্যানুয়ালি দল নির্বাচন করুন।')
                    ->form(function (Tournament $record): array {
                        $teamOptions = $record->teams()->orderBy('teams.name')->pluck('teams.name', 'teams.id')->toArray();

                        return [
                            Radio::make('mode')
                                ->label('Selection Mode')
                                ->options([
                                    'auto' => 'Automatic from Top 4 Standings (Points & NRR)',
                                    'manual' => 'Manual Admin Selection',
                                ])
                                ->default('auto')
                                ->live()
                                ->required(),

                            Select::make('pairing')
                                ->label('Auto Seeding Pairing')
                                ->options([
                                    '1v4_2v3' => 'Standard: #1 vs #4 and #2 vs #3',
                                    '1v2_3v4' => 'Qualifier Style: #1 vs #2 and #3 vs #4',
                                ])
                                ->default('1v4_2v3')
                                ->visible(fn (Get $get): bool => $get('mode') === 'auto')
                                ->required(fn (Get $get): bool => $get('mode') === 'auto'),

                            Select::make('sf1_team_one_id')
                                ->label('Semi-Final 1 — Team A')
                                ->options($teamOptions)
                                ->searchable()
                                ->visible(fn (Get $get): bool => $get('mode') === 'manual')
                                ->required(fn (Get $get): bool => $get('mode') === 'manual'),

                            Select::make('sf1_team_two_id')
                                ->label('Semi-Final 1 — Team B')
                                ->options($teamOptions)
                                ->searchable()
                                ->visible(fn (Get $get): bool => $get('mode') === 'manual')
                                ->required(fn (Get $get): bool => $get('mode') === 'manual'),

                            Select::make('sf2_team_one_id')
                                ->label('Semi-Final 2 — Team A')
                                ->options($teamOptions)
                                ->searchable()
                                ->visible(fn (Get $get): bool => $get('mode') === 'manual')
                                ->required(fn (Get $get): bool => $get('mode') === 'manual'),

                            Select::make('sf2_team_two_id')
                                ->label('Semi-Final 2 — Team B')
                                ->options($teamOptions)
                                ->searchable()
                                ->visible(fn (Get $get): bool => $get('mode') === 'manual')
                                ->required(fn (Get $get): bool => $get('mode') === 'manual'),

                            TextInput::make('total_overs')
                                ->label('Overs per Innings')
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(50)
                                ->default(20)
                                ->required(),

                            Checkbox::make('replace_existing')
                                ->label('Replace existing upcoming Semi-Final fixtures')
                                ->default(false),
                        ];
                    })
                    ->action(function (Tournament $record, array $data): void {
                        try {
                            $manualMatchups = null;
                            if ($data['mode'] === 'manual') {
                                $manualMatchups = [
                                    [
                                        'team_one_id' => (int) $data['sf1_team_one_id'],
                                        'team_two_id' => (int) $data['sf1_team_two_id'],
                                    ],
                                    [
                                        'team_one_id' => (int) $data['sf2_team_one_id'],
                                        'team_two_id' => (int) $data['sf2_team_two_id'],
                                    ],
                                ];
                            }

                            $created = app(KnockoutStageService::class)->generateSemiFinals(
                                tournament: $record,
                                mode: $data['mode'],
                                pairing: $data['pairing'] ?? '1v4_2v3',
                                manualMatchups: $manualMatchups,
                                totalOvers: (int) ($data['total_overs'] ?? 20),
                                replaceExisting: (bool) ($data['replace_existing'] ?? false)
                            );

                            Notification::make()
                                ->title("{$created->count()}টি সেমি-ফাইনাল ফিক্সচার তৈরি হয়েছে!")
                                ->success()
                                ->send();
                        } catch (InvalidArgumentException $e) {
                            Notification::make()
                                ->title($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                Action::make('generate_final')
                    ->label('Final')
                    ->icon('heroicon-m-star')
                    ->color('warning')
                    ->modalHeading(fn (Tournament $record) => "{$record->name} — ফাইনাল সেটআপ")
                    ->modalDescription('সেমি-ফাইনাল বিজয়ী (অথবা টপ-২ স্ট্যান্ডিংস) থেকে অটো জেনারেট করুন বা ম্যানুয়ালি নির্বাচন করুন।')
                    ->form(function (Tournament $record): array {
                        $teamOptions = $record->teams()->orderBy('teams.name')->pluck('teams.name', 'teams.id')->toArray();

                        return [
                            Radio::make('mode')
                                ->label('Selection Mode')
                                ->options([
                                    'auto' => 'Automatic (Semi-Final Winners, or Top 2 Standings)',
                                    'manual' => 'Manual Admin Selection',
                                ])
                                ->default('auto')
                                ->live()
                                ->required(),

                            Select::make('team_one_id')
                                ->label('Finalist 1')
                                ->options($teamOptions)
                                ->searchable()
                                ->visible(fn (Get $get): bool => $get('mode') === 'manual')
                                ->required(fn (Get $get): bool => $get('mode') === 'manual'),

                            Select::make('team_two_id')
                                ->label('Finalist 2')
                                ->options($teamOptions)
                                ->searchable()
                                ->visible(fn (Get $get): bool => $get('mode') === 'manual')
                                ->required(fn (Get $get): bool => $get('mode') === 'manual'),

                            TextInput::make('total_overs')
                                ->label('Overs per Innings')
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(50)
                                ->default(20)
                                ->required(),

                            Checkbox::make('replace_existing')
                                ->label('Replace existing upcoming Final fixture')
                                ->default(false),
                        ];
                    })
                    ->action(function (Tournament $record, array $data): void {
                        try {
                            app(KnockoutStageService::class)->generateFinal(
                                tournament: $record,
                                mode: $data['mode'],
                                teamOneId: isset($data['team_one_id']) ? (int) $data['team_one_id'] : null,
                                teamTwoId: isset($data['team_two_id']) ? (int) $data['team_two_id'] : null,
                                totalOvers: (int) ($data['total_overs'] ?? 20),
                                replaceExisting: (bool) ($data['replace_existing'] ?? false)
                            );

                            Notification::make()
                                ->title('ফাইনাল ফিক্সচার সফলভাবে তৈরি হয়েছে!')
                                ->success()
                                ->send();
                        } catch (InvalidArgumentException $e) {
                            Notification::make()
                                ->title($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
