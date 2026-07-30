export type ImportState =
    'pending' | 'processing' | 'completed' | 'completed_with_errors' | 'failed';

export type Resolution = 'hour' | 'day' | 'month';

export interface Instrument {
    id: number;
    symbol: string;
    name: string;
    currency: string;
}

export interface InstrumentPage {
    data: Instrument[];
}

export interface ImportStarted {
    id: number;
    status: ImportState;
    message: string;
}

export interface ImportErrorPreview {
    row_number: number;
    errors: string[];
    raw_data: Array<string | null> | null;
}

export interface ImportErrorRow extends ImportErrorPreview {
    id: number;
    created_at: string | null;
}

export interface ImportStatus {
    id: number;
    status: ImportState;
    total_rows: number;
    processed_rows: number;
    failed_rows: number;
    handled_rows: number;
    progress: number | null;
    is_terminal: boolean;
    completed_chunks: number;
    errors: ImportErrorPreview[];
    errors_truncated: boolean;
}

export interface ImportErrorsMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export interface ImportErrorsResponse {
    data: ImportErrorRow[];
    meta: ImportErrorsMeta;
}

export interface Statistic {
    period: string;
    trades: number;
    volume: number;
    min_price: number;
    max_price: number;
    vwap: number | null;
}

export interface StatisticsResponse {
    id: number;
    instrument: string;
    statistics: Statistic[];
}

export interface ApiErrorResponse {
    message?: string;
    errors?: Record<string, string[]>;
}
