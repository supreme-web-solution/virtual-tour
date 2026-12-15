export type SearchStatus = 'queued' | 'running' | 'completed' | 'failed';

export type SearchResult = {
    place_id: string;
    name: string;
    address: string | null;
    city: string | null;
    country: string | null;
    phone: string | null;
    email: string | null;
    website: string | null;
    maps_url: string | null;
    rating: number | null;
    reviews_count: number | null;
    type: string | null;
};

export type SearchSummary = {
    id: string;
    what: string;
    where: string;
    status: SearchStatus;
    results_count: number;
    added_count: number;
    user: string | null;
    created_at: string;
};

export type SearchCriteria = {
    terms: string[];
    location: string;
    max_results: number;
    min_rating: number | null;
    min_reviews: number | null;
    website: string;
};

export type SelectedSearch = {
    id: string;
    what: string;
    where: string;
    criteria: SearchCriteria;
    status: SearchStatus;
    error: string | null;
    results: SearchResult[];
    existing: string[];
    progress: { step: number; terms: string[] };
    completed_at: string | null;
};
