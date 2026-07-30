<?php

namespace App\Actions;

use App\Models\ImportError;
use App\Models\ImportProcess;

class ListTradeImportErrorsAction
{
    /**
     * @return array{
     *     data: list<array{
     *         id: int,
     *         row_number: int,
     *         errors: list<string>,
     *         raw_data: list<string|null>|null,
     *         created_at: string|null
     *     }>,
     *     meta: array{
     *         current_page: int,
     *         last_page: int,
     *         per_page: int,
     *         total: int,
     *         from: int|null,
     *         to: int|null
     *     }
     * }
     */
    public function execute(
        ImportProcess $process,
        int $page,
        int $perPage
    ): array {
        $errors = $process->errors()
            ->orderBy('row_number')
            ->orderBy('id')
            ->paginate(
                perPage: $perPage,
                page: $page,
            );

        $data = $errors->getCollection()
            ->map(
                /** @return array{id: int, row_number: int, errors: list<string>, raw_data: list<string|null>|null, created_at: string|null} */
                static fn (ImportError $error): array => [
                    'id' => $error->id,
                    'row_number' => $error->row_number,
                    'errors' => $error->errors,
                    'raw_data' => $error->raw_data,
                    'created_at' => $error->created_at?->toISOString(),
                ],
            )
            ->values()
            ->all();

        return [
            'data' => array_values($data),
            'meta' => [
                'current_page' => $errors->currentPage(),
                'last_page' => $errors->lastPage(),
                'per_page' => $errors->perPage(),
                'total' => $errors->total(),
                'from' => $errors->firstItem(),
                'to' => $errors->lastItem(),
            ],
        ];
    }
}
