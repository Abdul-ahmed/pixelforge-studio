import { watchDebounced } from '@vueuse/core';
import { ref, watch } from 'vue';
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
    const updating = ref(true);
    let request: AbortController | undefined;

    async function load(query: EstimateInput): Promise<void> {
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
                updating.value = false;
            }
        } catch {
            if (request === current) {
                estimate.value = null;
                failed.value = true;
                updating.value = false;
            }
        }
    }

    // The shown price is out of date as soon as anything changes. Drop any request
    // still running too, so its answer can't pass for the new price.
    watch(
        input,
        () => {
            request?.abort();
            request = undefined;
            updating.value = true;
        },
        { deep: true },
    );

    watchDebounced(input, load, { debounce: 250, immediate: true, deep: true });

    return { estimate, failed, updating };
}
