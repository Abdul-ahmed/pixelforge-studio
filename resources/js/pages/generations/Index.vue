<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import GenerationCard from '@/components/GenerationCard.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index } from '@/routes/generations';
import type { Generation, Paginated } from '@/types';

const props = defineProps<{
    generations: Paginated<Generation>;
    spent: string;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'History', href: index() }] },
});

// Only ask for updates while something on this page can still change.
const isWaiting = computed(() =>
    props.generations.data.some(
        (generation) =>
            generation.status === 'queued' ||
            generation.status === 'processing' ||
            (generation.status === 'succeeded' && !generation.image_url),
    ),
);

const { start, stop } = usePoll(
    2000,
    { only: ['generations', 'spent'] },
    { autoStart: false },
);

watch(isWaiting, (waiting) => (waiting ? start() : stop()), {
    immediate: true,
});
</script>

<template>
    <Head title="History" />

    <div class="space-y-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading title="History" :description="`Total spent: ${spent}`" />
            <Button as-child>
                <Link :href="dashboard()">Create an image</Link>
            </Button>
        </div>

        <p
            v-if="generations.data.length === 0"
            class="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            Nothing here yet. Your images will appear as soon as you create one.
        </p>

        <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <GenerationCard
                v-for="generation in generations.data"
                :key="generation.id"
                :generation="generation"
            />
        </div>

        <nav
            v-if="generations.meta.last_page > 1"
            class="flex items-center justify-between text-sm"
            aria-label="Pages"
        >
            <Link
                v-if="generations.links.prev"
                :href="generations.links.prev"
                class="underline underline-offset-4"
                >Newer</Link
            >
            <span v-else />
            <span class="text-muted-foreground"
                >Page {{ generations.meta.current_page }} of
                {{ generations.meta.last_page }}</span
            >
            <Link
                v-if="generations.links.next"
                :href="generations.links.next"
                class="underline underline-offset-4"
                >Older</Link
            >
            <span v-else />
        </nav>
    </div>
</template>
