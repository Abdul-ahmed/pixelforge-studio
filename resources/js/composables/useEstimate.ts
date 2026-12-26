import { watchDebounced } from '@vueuse/core';
import { ref } from 'vue';
import { estimate as estimateRoute } from '@/routes/generations';
import type { Estimate } from '@/types';

type EstimateInput = {
    characters: number;
    references: number;
    size: string;
    quality: string;
};

/**
 * Asks the server for the price, so the formula lives in one place.
 */
export function useEstimate(input: () => EstimateInput) {
    const estimate = ref<Estimate | null>(null);
    const failed = ref(false);
    let request: AbortController | undefined;

    async function load(query: EstimateInput): Promise<void> {
        // Drop the previous request, so a slow answer can't replace a newer one.
        request?.abort();
        const current = new AbortController();
        request = current;

        try {
            const response = await fetch(estimateRoute.url({ query }), {
                headers: { Accept: 'application/json' },
                signal: current.signal,
            });

            if (!response.ok) {
                throw new Error(`Estimate failed: ${response.status}`);
            }

            const body = (await response.json()) as Estimate;

            if (request === current) {
                estimate.value = body;
                failed.value = false;
            }
        } catch {
            if (request === current) {
                estimate.value = null;
                failed.value = true;
            }
        }
    }

    watchDebounced(input, load, { debounce: 250, immediate: true, deep: true });

    return { estimate, failed };
}
