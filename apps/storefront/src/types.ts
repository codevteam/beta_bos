export interface ProductVariant {
    id: number;
    product_id: number;
    sku: string;
    name: string | null;
    price: number;
    compare_at_price: number | null;
    stock_quantity: number | null;
    status: string;
    sort_order: number;
}

export interface ProductMedia {
    id: number;
    uuid: string;
    original_name: string;
    mime_type: string;
    size: number;
    visibility: string;
    status: string;
    sort_order: number;
    preview_url: string;
}

export interface Product {
    id: number;
    category_id: number | null;
    name: string;
    slug: string;
    description: string | null;
    status: string;
    sort_order: number;
    variants: ProductVariant[];
    media: ProductMedia[];
    created_at?: string;
    updated_at?: string;
}

export interface Category {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    sort_order: number;
    status: string;
}

export interface Paginated<T> {
    data: T[];
    links: { first: string; last: string; prev: string | null; next: string | null };
    meta: { current_page: number; last_page: number; per_page: number; total: number };
}