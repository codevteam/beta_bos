import axios from 'axios';

export type ApiError = {
    code: string;
    message: string | null;
    request_id: string;
    details?: Record<string, unknown>;
    errors?: Array<{ field: string; code: string; params?: Record<string, unknown> }>;
};

const http = axios.create({
    baseURL: '/api/v1',
    withCredentials: true,
    headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json',
        'Accept-Language': 'en',
    },
    xsrfCookieName: 'XSRF-TOKEN',
    xsrfHeaderName: 'X-XSRF-TOKEN',
});

http.interceptors.request.use(async (config) => {
    if (!document.cookie.match(/XSRF-TOKEN=/)) {
        await http.get('/sanctum/csrf-cookie', { baseURL: '/' });
    }
    return config;
});

http.interceptors.response.use(
    (response) => response,
    (error) => {
        const data = error.response?.data;
        const apiError: ApiError = {
            code: data?.code ?? 'server.error',
            message: data?.message ?? null,
            request_id: data?.request_id ?? String(Date.now()),
            details: data?.details,
            errors: data?.errors,
        };
        return Promise.reject({ ...error, apiError });
    },
);

export async function getCsrfCookie(): Promise<void> {
    await http.get('/sanctum/csrf-cookie', { baseURL: '/' });
}

export async function login(email: string, password: string): Promise<{ user: { id: number; name: string; email: string; mobile?: string } }> {
    const response = await http.post('/login', { email, password }, { baseURL: '/' });
    return response.data;
}

export async function register(
    storeName: string,
    managerFirstName: string,
    managerLastName: string,
    email: string,
    password: string,
): Promise<{ user: { id: number; name: string; email: string; mobile?: string } }> {
    const response = await http.post('/register', {
        store_name: storeName,
        manager_first_name: managerFirstName,
        manager_last_name: managerLastName,
        email,
        password,
        password_confirmation: password,
    }, { baseURL: '/' });
    return response.data;
}

export async function logout(): Promise<void> {
    await http.post('/logout', {}, { baseURL: '/' });
}

export async function fetchMe(): Promise<{ id: number; name: string; email: string; mobile?: string }> {
    const response = await http.get('/me');
    return response.data;
}

export async function fetchCategories(): Promise<Array<{ id: number; name: string; slug: string; status: string }>> {
    const response = await http.get('/store/categories');
    return response.data.categories ?? [];
}

export async function fetchProducts(): Promise<Array<ProductSummary>> {
    const response = await http.get('/store/products');
    return response.data.products ?? [];
}

export async function fetchProduct(id: number | string): Promise<ProductSummary> {
    const response = await http.get(`/store/products/${id}`);
    return response.data;
}

export async function createProduct(payload: {
    name: string;
    slug?: string;
    description?: string;
    category_id?: number | null;
    sort_order?: number;
    status?: string;
}): Promise<ProductSummary> {
    const response = await http.post('/store/products', payload);
    return response.data;
}

export async function updateProduct(
    id: number | string,
    payload: {
        name?: string;
        slug?: string;
        description?: string;
        category_id?: number | null;
        sort_order?: number;
        status?: string;
    },
): Promise<ProductSummary> {
    const response = await http.patch(`/store/products/${id}`, payload);
    return response.data;
}

export async function createVariant(
    productId: number | string,
    payload: {
        sku: string;
        name?: string;
        price: number;
        compare_at_price?: number | null;
        stock_quantity?: number | null;
        status?: string;
        sort_order?: number;
    },
): Promise<ProductVariant> {
    const response = await http.post(`/store/products/${productId}/variants`, payload);
    return response.data;
}

export async function updateVariant(
    productId: number | string,
    variantId: number | string,
    payload: {
        sku?: string;
        name?: string;
        price?: number;
        compare_at_price?: number | null;
        stock_quantity?: number | null;
        status?: string;
        sort_order?: number;
    },
): Promise<ProductVariant> {
    const response = await http.patch(`/store/products/${productId}/variants/${variantId}`, payload);
    return response.data;
}

export async function fetchMedia(productId: number | string): Promise<MediaSummary[]> {
    const response = await http.get(`/store/products/${productId}/media`);
    return response.data.media ?? [];
}

export async function uploadMedia(
    productId: number | string,
    file: File,
    visibility?: string,
): Promise<MediaSummary> {
    const form = new FormData();
    form.append('file', file);
    if (visibility) {
        form.append('visibility', visibility);
    }
    const response = await http.post(`/store/products/${productId}/media`, form, {
        headers: { 'Content-Type': 'multipart/form-data' },
    });
    return response.data;
}

export async function detachMedia(productId: number | string, mediaId: number | string): Promise<void> {
    await http.delete(`/store/products/${productId}/media/${mediaId}`);
}

export async function reorderMedia(
    productId: number | string,
    mediaAssetIds: Array<number | string>,
): Promise<MediaSummary[]> {
    const response = await http.patch(`/store/products/${productId}/media/reorder`, {
        media_asset_ids: mediaAssetIds,
    });
    return response.data.media ?? [];
}

export async function requestSignedUrl(mediaId: number | string): Promise<{ signed_url: string }> {
    const response = await http.post(`/store/media/${mediaId}/signed-url`);
    return response.data;
}

export type ProductVariant = {
    id: number;
    product_id: number;
    sku: string;
    name: string;
    price: number;
    compare_at_price: number | null;
    stock_quantity: number | null;
    status: string;
    sort_order: number;
    created_at: string | null;
    updated_at: string | null;
};

export type MediaSummary = {
    id: number;
    uuid: string;
    original_name: string;
    mime_type: string;
    size: number;
    visibility: string;
    status: string;
    sort_order: number;
};

export type ProductSummary = {
    id: number;
    category_id: number | null;
    name: string;
    slug: string;
    description: string | null;
    status: string;
    sort_order: number;
    variants: ProductVariant[];
    media: MediaSummary[];
    created_at: string | null;
    updated_at: string | null;
};

export type OrderItem = {
    id: number;
    variant_id: number | null;
    sku: string;
    name: string;
    price: number;
    quantity: number;
    total_amount: number;
};

export type OrderPayment = {
    id: number;
    status: string;
    amount: number;
    provider_payment_id: string | null;
};

export type Order = {
    id: number;
    status: string;
    total_amount: number;
    shipping_fee: number;
    currency: string;
    customer_name: string;
    customer_email: string;
    shipping_address: Record<string, unknown> | null;
    notes: string | null;
    items: OrderItem[];
    payment: OrderPayment | null;
    cancelled_at: string | null;
    paid_at: string | null;
    created_at: string | null;
    updated_at: string | null;
};

export async function fetchOrders(): Promise<Order[]> {
    const response = await http.get('/store/orders');
    return response.data.orders ?? [];
}

export async function fetchOrder(id: number | string): Promise<Order> {
    const response = await http.get(`/store/orders/${id}`);
    return response.data.order;
}

export async function cancelOrder(id: number | string): Promise<Order> {
    const response = await http.post(`/store/orders/${id}/cancel`);
    return response.data.order;
}

export { http };
