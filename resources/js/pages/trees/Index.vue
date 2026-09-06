<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Eye, Pencil, Plus, TreePine } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import DeleteTreeDialog from '@/components/DeleteTreeDialog.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { create, edit, show } from '@/routes/trees';

type Tree = {
    id: string;
    specie: string | null;
    trunk_width: number;
    height: number | null;
    status: string;
    created_at: string;
    deletable: boolean;
};

type PaginationMeta = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

type PaginationData = {
    data: Tree[];
    links: {
        prev: string | null;
        next: string | null;
    };
    meta: PaginationMeta;
};

defineProps<{
    trees: PaginationData;
}>();

defineOptions({
    layout: AppLayout,
});

function formatDate(dateString: string): string {
    return new Intl.DateTimeFormat('es-MX', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    }).format(new Date(dateString));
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

function statusVariant(status: string): 'success' | 'warning' | 'destructive' {
    if (status === 'healthy') {
        return 'success';
    }

    return status === 'pruned' ? 'warning' : 'destructive';
}
</script>

<template>
    <Head title="Inventario" />

    <div
        class="mx-auto flex h-full w-full max-w-7xl flex-1 flex-col gap-8 px-6 py-6 md:px-8 md:py-8"
    >
        <header
            class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"
        >
            <div class="space-y-1">
                <p class="text-sm font-medium text-steel">Inventario urbano</p>
                <h1 class="text-2xl font-semibold text-ink">Mis árboles</h1>
                <p class="text-sm text-steel">
                    {{ trees.meta.total }} registros en tu inventario.
                </p>
            </div>
            <Button as-child>
                <Link :href="create()">
                    <Plus />
                    Registrar árbol
                </Link>
            </Button>
        </header>

        <div
            v-if="trees.data.length === 0"
            class="flex min-h-80 flex-col items-center justify-center gap-4 border border-dashed border-hairline bg-surface-soft px-6 text-center"
        >
            <TreePine class="size-8 text-steel" />
            <div class="space-y-1">
                <h2 class="font-semibold text-ink">
                    Aún no hay árboles registrados
                </h2>
                <p class="text-sm text-steel">
                    Registra el primero para comenzar a construir tu inventario.
                </p>
            </div>
            <Button as-child>
                <Link :href="create()">Registrar árbol</Link>
            </Button>
        </div>

        <template v-else>
            <div class="grid gap-3 sm:hidden">
                <Card
                    v-for="tree in trees.data"
                    :key="tree.id"
                    class="gap-4 py-0"
                >
                    <div
                        class="flex items-start justify-between gap-4 px-6 pt-5"
                    >
                        <div class="min-w-0">
                            <Link
                                :href="show(tree.id)"
                                class="block truncate font-medium text-ink"
                            >
                                {{ tree.specie || 'Especie sin registrar' }}
                            </Link>
                            <p class="mt-1 text-sm text-steel">
                                {{ tree.trunk_width }} cm de tronco
                            </p>
                        </div>
                        <Badge :variant="statusVariant(tree.status)">{{
                            statusLabel(tree.status)
                        }}</Badge>
                    </div>
                    <div
                        class="flex items-center justify-between border-t border-hairline px-6 py-3"
                    >
                        <span class="text-xs text-steel">{{
                            formatDate(tree.created_at)
                        }}</span>
                        <div class="flex items-center gap-1">
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                aria-label="Ver árbol"
                                as-child
                            >
                                <Link :href="show(tree.id)"><Eye /></Link>
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                aria-label="Editar árbol"
                                as-child
                            >
                                <Link :href="edit(tree.id)"><Pencil /></Link>
                            </Button>
                            <DeleteTreeDialog
                                v-if="tree.deletable"
                                :tree-id="tree.id"
                                :tree-name="tree.specie"
                            />
                        </div>
                    </div>
                </Card>
            </div>

            <Card class="hidden gap-0 overflow-hidden py-0 sm:block">
                <table class="min-w-full divide-y divide-hairline-soft">
                    <thead class="border-b border-hairline bg-surface">
                        <tr>
                            <th
                                class="px-6 py-3 text-left text-xs font-semibold tracking-wider text-steel uppercase"
                            >
                                Especie
                            </th>
                            <th
                                class="px-6 py-3 text-left text-xs font-semibold tracking-wider text-steel uppercase"
                            >
                                Grosor
                            </th>
                            <th
                                class="px-6 py-3 text-left text-xs font-semibold tracking-wider text-steel uppercase"
                            >
                                Estado
                            </th>
                            <th
                                class="px-6 py-3 text-left text-xs font-semibold tracking-wider text-steel uppercase"
                            >
                                Registro
                            </th>
                            <th
                                class="px-6 py-3 text-right text-xs font-semibold tracking-wider text-steel uppercase"
                            >
                                Acciones
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-hairline-soft bg-card">
                        <tr
                            v-for="tree in trees.data"
                            :key="tree.id"
                            class="transition-colors hover:bg-surface/50"
                        >
                            <td
                                class="px-6 py-4 text-sm font-medium whitespace-nowrap text-ink"
                            >
                                {{ tree.specie || 'Sin registrar' }}
                            </td>
                            <td
                                class="px-6 py-4 text-sm whitespace-nowrap text-steel"
                            >
                                {{ tree.trunk_width }} cm
                            </td>
                            <td class="px-6 py-4 text-sm whitespace-nowrap">
                                <Badge :variant="statusVariant(tree.status)">
                                    {{ statusLabel(tree.status) }}
                                </Badge>
                            </td>
                            <td
                                class="px-6 py-4 text-sm whitespace-nowrap text-steel"
                            >
                                {{ formatDate(tree.created_at) }}
                            </td>
                            <td
                                class="px-6 py-4 text-right text-sm font-medium whitespace-nowrap"
                            >
                                <div
                                    class="flex items-center justify-end gap-1"
                                >
                                    <Button
                                        variant="ghost"
                                        size="icon-sm"
                                        aria-label="Ver árbol"
                                        as-child
                                    >
                                        <Link :href="show(tree.id)"
                                            ><Eye
                                        /></Link>
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon-sm"
                                        aria-label="Editar árbol"
                                        as-child
                                    >
                                        <Link :href="edit(tree.id)"
                                            ><Pencil
                                        /></Link>
                                    </Button>
                                    <DeleteTreeDialog
                                        v-if="tree.deletable"
                                        :tree-id="tree.id"
                                        :tree-name="tree.specie"
                                    />
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </Card>
        </template>

        <div
            v-if="trees.meta.last_page > 1"
            class="flex flex-col gap-4 border-t border-hairline pt-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="text-sm text-steel">
                Mostrando
                {{ (trees.meta.current_page - 1) * trees.meta.per_page + 1 }}
                a
                {{
                    Math.min(
                        trees.meta.current_page * trees.meta.per_page,
                        trees.meta.total,
                    )
                }}
                de {{ trees.meta.total }} registros
            </div>
            <div class="flex gap-2">
                <Button
                    v-if="trees.links.prev"
                    variant="outline"
                    size="sm"
                    as-child
                >
                    <Link :href="trees.links.prev">Anterior</Link>
                </Button>
                <Button
                    v-if="trees.links.next"
                    variant="outline"
                    size="sm"
                    as-child
                >
                    <Link :href="trees.links.next">Siguiente</Link>
                </Button>
            </div>
        </div>
    </div>
</template>
