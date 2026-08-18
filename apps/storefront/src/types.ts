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

export interface StoreInfo {
    id: number;
    slug: string;
    name: string;
    host: string;
}

export interface Paginated<T> {
    data: T[];
    links: { first: string; last: string; prev: string | null; next: string | null };
    meta: { current_page: number; last_page: number; per_page: number; total: number };
}

export interface CartItem {
    id: number;
    variant_id: number;
    sku: string;
    name: string;
    price: number;
    quantity: number;
    total_amount: number;
}

export interface Cart {
    id: number;
    items: CartItem[];
    items_count: number;
    total_amount: number;
}

export interface CheckoutPayload {
    customer_name: string;
    customer_email: string;
    shipping_address: {
        line1: string;
        line2?: string;
        city: string;
        postal_code: string;
        country: string;
    };
    notes?: string;
}

export interface Order {
    id: number;
    status: string;
    total_amount: number;
    currency: string;
    shipping_fee: number;
    shipping_method: string;
    customer_name: string;
    customer_email: string;
    shipping_address: {
        line1: string;
        line2?: string;
        city: string;
        postal_code: string;
        country: string;
    };
    items: OrderItem[];
    payment: Payment | null;
    created_at?: string;
}

export interface OrderItem {
    id: number;
    variant_id: number;
    sku: string;
    name: string;
    price: number;
    quantity: number;
    total_amount: number;
}

export interface Payment {
    id: number;
    status: string;
    amount: number;
    currency: string;
    provider_payment_id: string;
    succeeded_at?: string;
}