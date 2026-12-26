<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import ReferenceImages from '@/components/ReferenceImages.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useEstimate } from '@/composables/useEstimate';
import { dashboard } from '@/routes';
import { store } from '@/routes/generations';

const props = defineProps<{
    sizes: string[];
    qualities: string[];
    maxPrompt: number;
    maxReferences: number;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Create', href: dashboard() }] },
});

const form = useForm({
    prompt: '',
    size: '1024x1024',
    quality: 'medium',
    reference_images: [] as string[],
});

// Count characters as people see them (an emoji is one), as Pixelforge does.
const characters = computed(() => [...form.prompt.trim()].length);
const tooLong = computed(() => characters.value > props.maxPrompt);
const references = computed(() =>
    form.reference_images.map((url) => url.trim()).filter(Boolean),
);

const { estimate, failed, updating } = useEstimate(() => ({
    characters: Math.min(characters.value, props.maxPrompt),
    references: references.value.length,
    size: form.size,
    quality: form.quality,
}));

const canSubmit = computed(
    () =>
        characters.value > 0 &&
        !tooLong.value &&
        estimate.value !== null &&
        !updating.value &&
        !form.processing,
);

const referenceError = computed(
    () =>
        Object.entries(form.errors).find(([field]) =>
            field.startsWith('reference_images'),
        )?.[1],
);

const sizeNames: Record<string, string> = {
    '1024x1024': 'Square',
    '1536x1024': 'Landscape',
    '1024x1536': 'Portrait',
};

function submit(): void {
    form.transform((data) => ({
        ...data,
        reference_images: references.value,
    })).post(store.url());
}
</script>

<template>
    <Head title="Create an image" />

    <form class="w-full max-w-2xl space-y-6 p-4" @submit.prevent="submit">
        <Heading
            title="Create an image"
            description="You only pay for images that succeed."
        />

        <div class="grid gap-2">
            <Label for="prompt">Prompt</Label>
            <textarea
                id="prompt"
                v-model="form.prompt"
                rows="5"
                required
                autofocus
                placeholder="A lighthouse on a cliff at dawn, oil painting"
                class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            />
            <p
                class="text-xs"
                :class="tooLong ? 'text-red-600' : 'text-muted-foreground'"
            >
                {{ characters.toLocaleString() }} /
                {{ maxPrompt.toLocaleString() }} characters
            </p>
            <InputError :message="form.errors.prompt" />
        </div>

        <fieldset class="grid gap-2">
            <legend class="mb-2 text-sm font-medium">Size</legend>
            <div class="flex flex-wrap gap-2">
                <label
                    v-for="size in sizes"
                    :key="size"
                    class="cursor-pointer rounded-md border px-4 py-2 text-sm has-checked:border-primary has-checked:bg-accent has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
                >
                    <input
                        v-model="form.size"
                        type="radio"
                        name="size"
                        :value="size"
                        class="sr-only"
                    />
                    {{ sizeNames[size] ?? size }}
                    <span class="block text-xs text-muted-foreground">{{
                        size
                    }}</span>
                </label>
            </div>
            <InputError :message="form.errors.size" />
        </fieldset>

        <fieldset class="grid gap-2">
            <legend class="mb-2 text-sm font-medium">Quality</legend>
            <div class="flex flex-wrap gap-2">
                <label
                    v-for="quality in qualities"
                    :key="quality"
                    class="cursor-pointer rounded-md border px-4 py-2 text-sm capitalize has-checked:border-primary has-checked:bg-accent has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
                >
                    <input
                        v-model="form.quality"
                        type="radio"
                        name="quality"
                        :value="quality"
                        class="sr-only"
                    />
                    {{ quality }}
                </label>
            </div>
            <InputError :message="form.errors.quality" />
        </fieldset>

        <ReferenceImages
            v-model="form.reference_images"
            :max="maxReferences"
            :error="referenceError"
        />

        <div class="rounded-lg border bg-muted/40 p-4" aria-live="polite">
            <p class="text-sm text-muted-foreground">Estimated cost</p>
            <template v-if="updating || estimate">
                <p
                    v-if="updating"
                    class="text-2xl font-semibold text-muted-foreground"
                >
                    Updating...
                </p>
                <p
                    v-else-if="estimate"
                    class="text-2xl font-semibold tabular-nums"
                >
                    {{ estimate.low }} – {{ estimate.high }}
                </p>
                <p class="mt-1 text-sm text-muted-foreground">
                    <template v-if="estimate && !updating"
                        >At most {{ estimate.max }}.</template
                    >
                    The exact cost is known once the image is finished. Failed
                    images are free.
                </p>
            </template>
            <p v-else-if="failed" class="text-sm text-red-600">
                Prices are unavailable right now. Please try again in a moment.
            </p>
        </div>

        <Button type="submit" size="lg" :disabled="!canSubmit">
            {{ form.processing ? 'Submitting…' : 'Generate image' }}
        </Button>
    </form>
</template>
