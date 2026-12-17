<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AuditLogResource\Pages;
use App\Models\AuditLog;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-finger-print';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-finger-print';

    protected static ?string $navigationLabel = 'गतिविधि (Audit)';

    protected static string|\UnitEnum|null $navigationGroup = 'सेटिङ';

    protected static ?string $modelLabel = 'Audit Log';

    protected static ?string $pluralModelLabel = 'Audit Log (गतिविधि)';

    protected static ?int $navigationSort = 95;

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('created_at')->label('समय')->dateTime(),
            TextEntry::make('user.name')->label('प्रयोगकर्ता'),
            TextEntry::make('event')->label('घटना'),
            TextEntry::make('auditable_type')->label('Record')->formatStateUsing(fn ($state, AuditLog $r) => class_basename((string) $state) . ' #' . $r->auditable_id),
            TextEntry::make('reason')->label('कारण')->placeholder('-'),
            TextEntry::make('ip')->label('IP'),
            TextEntry::make('old_json')->label('पहिले')->columnSpanFull()->state(fn (AuditLog $record) => $record->old_values ? json_encode($record->old_values, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : '-'),
            TextEntry::make('new_json')->label('पछि')->columnSpanFull()->state(fn (AuditLog $record) => $record->new_values ? json_encode($record->new_values, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : '-'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('समय')->dateTime('Y-m-d H:i')->sortable(),
                TextColumn::make('user.name')->label('प्रयोगकर्ता')->placeholder('System')->searchable(),
                TextColumn::make('event')->label('घटना')->badge()->color(fn ($state) => match ($state) {
                    'deleted', 'cancelled', 'reversed', 'login_failed' => 'danger', 'credit_override' => 'warning', 'created' => 'success', default => 'gray',
                }),
                TextColumn::make('auditable_type')->label('Record')->formatStateUsing(fn ($state, AuditLog $r) => class_basename((string) $state) . ' #' . $r->auditable_id),
                TextColumn::make('reason')->label('कारण')->limit(30),
                TextColumn::make('ip')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('event')->label('घटना')->options(fn () => AuditLog::query()->distinct()->pluck('event', 'event')->all()),
                SelectFilter::make('user_id')->label('प्रयोगकर्ता')->relationship('user', 'name'),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAuditLogs::route('/')];
    }
}
