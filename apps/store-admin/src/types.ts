export interface User {
    id: number;
    name: string;
    email: string;
    mobile?: string | null;
}

export interface StoreInfo {
    id: number;
    slug: string;
    name: string;
    host: string;
}

export type ProductStatus = 'active' | 'draft' | 'archived';
export type VariantStatus = 'active' | 'draft' | 'archived';
export type MediaVisibility = 'public' | 'private';

export interface ProductVariant {
    id: number;
    product_id: number;
    sku: string;
    name: string | null;
    price: number;
    compare_at_price: number | null;
    stock_quantity: number | null;
    status: VariantStatus;
    sort_order: number;
    created_at?: string;
    updated_at?: string;
}

export interface ProductMedia {
    id: number;
    uuid: string;
    original_name: string;
    mime_type: string;
    size: number;
    visibility: MediaVisibility;
    status: string;
    sort_order: number;
    preview_url: string | null;
}

export interface Product {
    id: number;
    category_id: number | null;
    name: string;
    slug: string;
    description: string | null;
    status: ProductStatus;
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
    created_at?: string;
    updated_at?: string;
}

export interface ProductPayload {
    name?: string;
    slug?: string;
    description?: string | null;
    category_id?: number | null;
    sort_order?: number;
    status?: ProductStatus;
}

export interface VariantPayload {
    sku?: string;
    name?: string | null;
    price?: number;
    compare_at_price?: number | null;
    stock_quantity?: number | null;
    status?: VariantStatus;
    sort_order?: number;
}
