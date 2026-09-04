<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';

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
    return new Date(dateString).toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    });
}

function confirmDelete(e: Event): void {
    if (!confirm('Are you sure you want to delete this tree?')) {
        e.preventDefault();
    }
}
</script>

<template>
    <Head title="My Trees" />

    <div class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-bold">My Trees</h1>
            <Button as-child><Link href="/trees/create">
                Create Tree
            </Link></Button>
        </div>

        <div class="rounded-lg border bg-white shadow">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                            Species
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                            Trunk Width
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                            Status
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                            Created
                        </th>
                        <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">
                            Actions
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 bg-white">
                    <tr v-if="trees.data.length === 0">
                        <td colspan="5" class="px-6 py-8 text-center text-gray-500">
                            <p class="mb-4">No trees found. Create your first tree!</p>
                            <Button as-child><Link href="/trees/create">
                                Create Tree
                            </Link></Button>
                        </td>
                    </tr>
                    <tr v-for="tree in trees.data" :key="tree.id">
                        <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-900">
                            {{ tree.specie || 'Unknown' }}
                        </td>
                        <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-500">
                            {{ tree.trunk_width }} cm
                        </td>
                        <td class="whitespace-nowrap px-6 py-4 text-sm">
                            <span
                                class="inline-flex rounded-full px-2 py-1 text-xs font-semibold"
                                :class="{
                                    'bg-green-100 text-green-800': tree.status === 'healthy',
                                    'bg-yellow-100 text-yellow-800': tree.status === 'pruned',
                                    'bg-red-100 text-red-800': tree.status === 'cut_down',
                                }"
                            >
                                {{ tree.status.replace('_', ' ') }}
                            </span>
                        </td>
                        <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-500">
                            {{ formatDate(tree.created_at) }}
                        </td>
                        <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium">
                            <div class="flex items-center justify-end gap-2">
                                <Button variant="outline" size="sm" as-child><Link :href="`/trees/${tree.id}`">
                                    View
                                </Link></Button>
                                <Button variant="outline" size="sm" as-child><Link :href="`/trees/${tree.id}/edit`">
                                    Edit
                                </Link></Button>
                                <Form
                                    v-if="tree.deletable"
                                    :action="`/trees/${tree.id}`"
                                    method="delete"
                                    as="button"
                                    @submit="confirmDelete"
                                    class="inline-flex items-center justify-center rounded-md bg-destructive px-3 py-1.5 text-sm font-medium text-white hover:bg-destructive/90"
                                >
                                    Delete
                                </Form>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>

            <div v-if="trees.meta.last_page > 1" class="flex items-center justify-between border-t px-6 py-3">
                <div class="text-sm text-gray-700">
                    Showing {{ (trees.meta.current_page - 1) * trees.meta.per_page + 1 }} to
                    {{ Math.min(trees.meta.current_page * trees.meta.per_page, trees.meta.total) }} of {{ trees.meta.total }} results
                </div>
                <div class="flex gap-2">
                    <Button
                        v-if="trees.links.prev"
                        variant="outline"
                        size="sm"
                        as-child
                    ><Link :href="trees.links.prev">
                        Previous
                    </Link></Button>
                    <Button
                        v-if="trees.links.next"
                        variant="outline"
                        size="sm"
                        as-child
                    ><Link :href="trees.links.next">
                        Next
                    </Link></Button>
                </div>
            </div>
        </div>
    </div>
</template>
