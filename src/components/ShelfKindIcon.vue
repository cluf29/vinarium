<template>
	<span class="shelf-kind-icon" :class="`shelf-kind-icon--${resolvedKind}`" aria-hidden="true">
		<FridgeOutline v-if="resolvedKind === 'fridge'" :size="size" />
		<Bookshelf v-else-if="resolvedKind === 'shelf'" :size="size" />
		<ArchiveOutline v-else :size="size" />
	</span>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import FridgeOutline from 'vue-material-design-icons/FridgeOutline.vue'
import Bookshelf from 'vue-material-design-icons/Bookshelf.vue'
import ArchiveOutline from 'vue-material-design-icons/ArchiveOutline.vue'
import type { ShelfKind } from '@/types/api'
import { normalizeShelfKind } from '@/utils/shelf'

const props = withDefaults(defineProps<{ kind?: string | null; size?: number }>(), {
	kind: 'shelf',
	size: 16,
})

const resolvedKind = computed<ShelfKind>(() => normalizeShelfKind(props.kind))
</script>

<style scoped>
.shelf-kind-icon {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	flex-shrink: 0;
	line-height: 0;
}
</style>
