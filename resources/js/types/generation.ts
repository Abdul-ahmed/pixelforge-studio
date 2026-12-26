export type GenerationStatus = 'queued' | 'processing' | 'succeeded' | 'failed';

export type Generation = {
    id: string;
    prompt: string;
    size: string;
    quality: string;
    references: number;
    status: GenerationStatus;
    estimate: string;
    estimate_max: string;
    cost: string | null;
    cost_exact: string | null;
    image_url: string | null;
    error: string | null;
    created_at: string;
};

export type Estimate = {
    low: string;
    high: string;
    max: string;
};

export type Paginated<T> = {
    data: T[];
    links: { prev: string | null; next: string | null };
    meta: { current_page: number; last_page: number; total: number };
};
