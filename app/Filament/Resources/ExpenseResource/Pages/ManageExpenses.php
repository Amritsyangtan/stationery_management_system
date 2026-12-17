<?php

namespace App\Filament\Resources\ExpenseResource\Pages;

use App\Filament\Resources\ExpenseResource;
use App\Models\Account;
use App\Services\Numbering\DocumentNumberService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageExpenses extends ManageRecords
{
    protected static string $resource = ExpenseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->mutateDataUsing(function (array $data) {
                $data['expense_no'] = app(DocumentNumberService::class)->next('expense', $data['expense_date']);
                $data['account_id'] = Account::forMethod($data['method'])->id;
                $data['status'] = 'pending';
                $data['created_by'] = auth()->id();

                return $data;
            }),
        ];
    }
}
