<script setup lang="ts">
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Spinner } from '@/components/ui/spinner';
import type { Generation } from '@/types';

const props = defineProps<{ generation: Generation }>();

const isActive = computed(
    () =>
        props.generation.status === 'queued' ||
        props.generation.status === 'processing',
);

const placeholder = computed(
    () =>
        ({
            queued: 'Waiting to start',
            processing: 'Creating your image',
            succeeded: 'Saving your image',
            failed: 'No image',
        })[props.generation.status],
);

const badgeVariant = computed(
    () =>
        ({
            queued: 'outline',
            processing: 'secondary',
            succeeded: 'default',
            failed: 'destructive',
        })[props.generation.status] as
            | 'outline'
            | 'secondary'
            | 'default'
            | 'destructive',
);
</script>

<template>
    <article class="flex flex-col overflow-hidden rounded-xl border">
        <a
            v-if="generation.image_url"
            :href="generation.image_url"
            target="_blank"
            class="block aspect-square bg-muted"
        >
            <img
                :src="generation.image_url"
                :alt="generation.prompt"
                loading="lazy"
                class="size-full object-contain"
            />
        </a>
        <div
            v-else
            class="flex aspect-square items-center justify-center gap-2 bg-muted text-sm text-muted-foreground"
        >
            <Spinner v-if="generation.status !== 'failed'" />
            {{ placeholder }}
        </div>

        <div class="flex flex-1 flex-col gap-3 p-4">
            <div class="flex items-center justify-between gap-2">
                <Badge :variant="badgeVariant" class="capitalize">{{
                    generation.status
                }}</Badge>
                <time
                    :datetime="generation.created_at"
                    class="text-xs text-muted-foreground"
                    >{{
                        new Date(generation.created_at).toLocaleString()
                    }}</time
                >
            </div>

            <p class="line-clamp-3 text-sm" :title="generation.prompt">
                {{ generation.prompt }}
            </p>
            <p class="text-xs text-muted-foreground">
                {{ generation.size }} · {{ generation.quality }} quality
                <template v-if="generation.references">
                    · {{ generation.references }} reference{{
                        generation.references === 1 ? '' : 's'
                    }}</template
                >
            </p>

            <p
                v-if="generation.error"
                class="text-sm text-red-600 dark:text-red-500"
            >
                {{ generation.error }}
            </p>

            <dl class="mt-auto grid gap-1 border-t pt-3 text-sm tabular-nums">
                <div class="flex justify-between gap-2">
                    <dt class="text-muted-foreground">Estimated</dt>
                    <dd :title="`At most ${generation.estimate_max}`">
                        {{ generation.estimate }}
                    </dd>
                </div>
                <div class="flex justify-between gap-2 font-medium">
                    <dt>Actual cost</dt>
                    <dd v-if="isActive" class="text-muted-foreground">
                        Not known yet
                    </dd>
                    <dd v-else-if="generation.status === 'failed'">Free</dd>
                    <dd v-else :title="`Exactly ${generation.cost_exact}`">
                        {{ generation.cost }}
                    </dd>
                </div>
            </dl>
        </div>
    </article>
</template>
