<script setup lang="ts">
import { Plus, X } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

defineProps<{ max: number; error?: string }>();

// Kept out of the template: vue-tsc 3.3 misreads the // in a literal attribute there.
const example = 'https://example.com/style.png';

const urls = defineModel<string[]>({ required: true });

function change(position: number, url: string | number): void {
    urls.value = urls.value.map((old, i) => (i === position ? `${url}` : old));
}

function remove(position: number): void {
    urls.value = urls.value.filter((_, i) => i !== position);
}
</script>

<template>
    <div class="grid gap-2">
        <p class="text-sm font-medium">
            Reference images
            <span class="font-normal text-muted-foreground"
                >(optional, up to {{ max }})</span
            >
        </p>
        <div v-for="(url, position) in urls" :key="position" class="flex gap-2">
            <Input
                :model-value="url"
                type="url"
                :placeholder="example"
                :aria-label="`Reference image URL ${position + 1}`"
                @update:model-value="change(position, $event)"
            />
            <Button
                type="button"
                variant="ghost"
                size="icon"
                :aria-label="`Remove reference image ${position + 1}`"
                @click="remove(position)"
            >
                <X />
            </Button>
        </div>
        <Button
            v-if="urls.length < max"
            type="button"
            variant="outline"
            size="sm"
            class="justify-self-start"
            @click="urls = [...urls, '']"
        >
            <Plus /> Add image URL
        </Button>
        <InputError :message="error" />
    </div>
</template>
