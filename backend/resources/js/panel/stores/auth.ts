import { reactive, computed } from 'vue';
import { fetchMe, logout as apiLogout } from '@/api/client';

export type User = {
    id: number;
    name: string;
    email: string;
    mobile?: string;
};

type AuthState = {
    user: User | null;
    loading: boolean;
    initialized: boolean;
};

const state = reactive<AuthState>({
    user: null,
    loading: false,
    initialized: false,
});

export const auth = {
    isAuthenticated: computed(() => state.user !== null),
    user: computed(() => state.user),
    loading: computed(() => state.loading),
    initialized: computed(() => state.initialized),

    async init(): Promise<void> {
        if (state.initialized) return;
        state.loading = true;
        try {
            state.user = await fetchMe();
        } catch {
            state.user = null;
        } finally {
            state.initialized = true;
            state.loading = false;
        }
    },

    async login(email: string, password: string): Promise<void> {
        state.loading = true;
        try {
            const data = await import('@/api/client').then((m) => m.login(email, password));
            state.user = data.user;
            state.initialized = true;
        } finally {
            state.loading = false;
        }
    },

    async logout(): Promise<void> {
        state.loading = true;
        try {
            await apiLogout();
        } finally {
            state.user = null;
            state.initialized = true;
            state.loading = false;
        }
    },
};
