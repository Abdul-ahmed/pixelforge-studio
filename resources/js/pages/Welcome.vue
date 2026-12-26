<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';
</script>

<template>
    <Head title="Generate images" />

    <main
        class="flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 text-center text-foreground"
    >
        <h1 class="text-4xl font-semibold tracking-tight">Pixelforge Studio</h1>
        <p class="max-w-md text-muted-foreground">
            Describe an image, see what it will cost, and pay only if it
            succeeds.
        </p>
        <Button v-if="$page.props.auth.user" as-child size="lg">
            <Link :href="dashboard()">Create an image</Link>
        </Button>
        <div v-else class="flex gap-3">
            <Button as-child size="lg">
                <Link :href="register()">Create an account</Link>
            </Button>
            <Button as-child size="lg" variant="outline">
                <Link :href="login()">Log in</Link>
            </Button>
        </div>
    </main>
</template>
