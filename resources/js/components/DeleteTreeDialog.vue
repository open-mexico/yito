<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import { destroy } from '@/actions/App/Http/Controllers/TreeController';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

defineProps<{
    treeId: string;
    treeName: string | null;
}>();
</script>

<template>
    <Dialog>
        <DialogTrigger as-child>
            <Button variant="destructive" size="sm">
                <Trash2 />
                Eliminar
            </Button>
        </DialogTrigger>
        <DialogContent>
            <Form
                v-bind="destroy.form(treeId)"
                :options="{ preserveScroll: true }"
                class="space-y-6"
                v-slot="{ processing }"
            >
                <DialogHeader>
                    <DialogTitle>¿Eliminar este árbol?</DialogTitle>
                    <DialogDescription>
                        El registro de {{ treeName ?? 'este árbol' }} se
                        eliminará de tu inventario. Esta acción no se puede
                        deshacer.
                    </DialogDescription>
                </DialogHeader>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="outline" :disabled="processing"
                            >Cancelar</Button
                        >
                    </DialogClose>
                    <Button
                        type="submit"
                        variant="destructive"
                        :disabled="processing"
                    >
                        {{ processing ? 'Eliminando...' : 'Eliminar árbol' }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
