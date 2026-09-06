<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import {
    CircleAlert,
    CircleCheck,
    Leaf,
    Scissors,
    TreePine,
} from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { dashboard } from '@/routes';
import { create, index, show } from '@/routes/trees';

type Tree = {
    id: string;
    specie: string | null;
    trunk_width: number;
    height: number | null;
    status: string;
    created_at: string;
};

type DashboardStats = {
    total: number;
    healthy: number;
    pruned: number;
    cutDown: number;
};

defineProps<{
    dashboardStats: DashboardStats;
    recentTrees: { data: Tree[] };
}>();

setLayoutProps({
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
});

function formatDate(dateString: string): string {
    return new Intl.DateTimeFormat('es-MX', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(new Date(dateString));
}

function statusVariant(status: string): 'success' | 'warning' | 'destructive' {
    if (status === 'healthy') {
        return 'success';
    }

    return status === 'pruned' ? 'warning' : 'destructive';
}

function statusLabel(status: string): string {
    return (
        {
            healthy: 'Saludable',
            pruned: 'Podado',
            cut_down: 'Talado',
        }[status] ?? status
    );
}
</script>

<template>
    <Head title="Dashboard" />

    <div
        class="mx-auto flex h-full w-full max-w-7xl flex-1 flex-col gap-8 px-6 py-6 md:px-8 md:py-8"
    >
        <header
            class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"
        >
            <div class="space-y-1">
                <p class="text-sm font-medium text-steel">Inventario urbano</p>
                <h1 class="text-2xl font-semibold text-ink">
                    Resumen de arbolado
                </h1>
            </div>
            <Button as-child>
                <Link :href="create()">
                    <TreePine />
                    Registrar árbol
                </Link>
            </Button>
        </header>

        <section
            class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"
            aria-label="Resumen del inventario"
        >
            <Card class="min-h-36 gap-0 py-0">
                <CardContent class="flex h-full flex-col justify-between py-6">
                    <TreePine class="size-5 text-ink" />
                    <div>
                        <p class="text-sm text-steel">Árboles registrados</p>
                        <p class="mt-1 text-3xl font-semibold text-ink">
                            {{ dashboardStats.total }}
                        </p>
                    </div>
                </CardContent>
            </Card>
            <Card class="min-h-36 gap-0 py-0">
                <CardContent class="flex h-full flex-col justify-between py-6">
                    <CircleCheck class="size-5 text-brand-green-deep" />
                    <div>
                        <p class="text-sm text-steel">Saludables</p>
                        <p class="mt-1 text-3xl font-semibold text-ink">
                            {{ dashboardStats.healthy }}
                        </p>
                    </div>
                </CardContent>
            </Card>
            <Card class="min-h-36 gap-0 py-0">
                <CardContent class="flex h-full flex-col justify-between py-6">
                    <Scissors class="size-5 text-brand-warn" />
                    <div>
                        <p class="text-sm text-steel">Podados</p>
                        <p class="mt-1 text-3xl font-semibold text-ink">
                            {{ dashboardStats.pruned }}
                        </p>
                    </div>
                </CardContent>
            </Card>
            <Card class="min-h-36 gap-0 py-0">
                <CardContent class="flex h-full flex-col justify-between py-6">
                    <CircleAlert class="size-5 text-brand-error" />
                    <div>
                        <p class="text-sm text-steel">Talados</p>
                        <p class="mt-1 text-3xl font-semibold text-ink">
                            {{ dashboardStats.cutDown }}
                        </p>
                    </div>
                </CardContent>
            </Card>
        </section>

        <section aria-labelledby="recent-trees-title">
            <Card class="gap-0 overflow-hidden py-0">
                <CardHeader class="border-b border-hairline py-5">
                    <CardTitle
                        id="recent-trees-title"
                        class="text-base font-semibold text-ink"
                        >Registros recientes</CardTitle
                    >
                    <Button
                        variant="ghost"
                        size="sm"
                        class="justify-self-end"
                        as-child
                    >
                        <Link :href="index()">Ver inventario</Link>
                    </Button>
                </CardHeader>
                <CardContent
                    v-if="recentTrees.data.length"
                    class="divide-y divide-hairline px-0"
                >
                    <Link
                        v-for="tree in recentTrees.data"
                        :key="tree.id"
                        :href="show(tree.id)"
                        class="grid min-h-18 grid-cols-[minmax(0,1fr)_auto] items-center gap-4 px-6 py-4 transition-colors hover:bg-surface/70"
                    >
                        <div class="min-w-0">
                            <p class="truncate font-medium text-ink">
                                {{ tree.specie ?? 'Especie sin registrar' }}
                            </p>
                            <p class="mt-0.5 text-sm text-steel">
                                {{ tree.trunk_width }} cm de tronco ·
                                {{ formatDate(tree.created_at) }}
                            </p>
                        </div>
                        <Badge :variant="statusVariant(tree.status)">{{
                            statusLabel(tree.status)
                        }}</Badge>
                    </Link>
                </CardContent>
                <CardContent
                    v-else
                    class="flex min-h-48 flex-col items-center justify-center gap-3 py-8 text-center"
                >
                    <Leaf class="size-7 text-steel" />
                    <div class="space-y-1">
                        <p class="font-medium text-ink">
                            Aún no hay árboles registrados
                        </p>
                        <p class="text-sm text-steel">
                            Registra el primero para comenzar tu inventario.
                        </p>
                    </div>
                    <Button variant="outline" size="sm" as-child>
                        <Link :href="create()">Registrar árbol</Link>
                    </Button>
                </CardContent>
            </Card>
        </section>
    </div>
</template>
