<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';

const props = defineProps({
    modelValue: { type: [String, Number], default: '' },
    options: { type: Array, default: () => [] },
    placeholder: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
    ariaLabel: { type: String, default: undefined },
});
const emit = defineEmits(['update:modelValue']);

const open = ref(false);
const flip = ref(false);
const active = ref(-1);
const root = ref(null);
const list = ref(null);
const trigger = ref(null);
const listId = useId();
let search = '';
let searchTimer;

const selectedIndex = computed(() => props.options.findIndex((option) => same(option.value, props.modelValue)));
const selected = computed(() => props.options[selectedIndex.value] || null);
const selectedLabel = computed(() => selected.value?.label || props.placeholder || '');

function same(left, right) {
    return String(left ?? '') === String(right ?? '');
}

function scrollActive() {
    nextTick(() => list.value?.children[active.value]?.scrollIntoView({ block: 'nearest' }));
}

function positionMenu() {
    const rect = trigger.value?.getBoundingClientRect();
    if (!rect) return;
    const spaceBelow = window.innerHeight - rect.bottom;
    const spaceAbove = rect.top;
    const estimated = Math.min(280, props.options.length * 42 + 16);
    flip.value = spaceBelow < estimated && spaceAbove > spaceBelow;
}

function openList() {
    if (props.disabled || !props.options.length) return;
    open.value = true;
    active.value = Math.max(selectedIndex.value, 0);
    positionMenu();
    scrollActive();
}

function close() {
    open.value = false;
    active.value = -1;
    search = '';
}

function toggle() {
    if (open.value) close();
    else openList();
}

function choose(option) {
    emit('update:modelValue', option.value);
    close();
    trigger.value?.focus();
}

function move(index) {
    if (!props.options.length) return;
    active.value = Math.min(Math.max(index, 0), props.options.length - 1);
    scrollActive();
}

function typeahead(key) {
    search += key.toLowerCase();
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => { search = ''; }, 700);
    const start = open.value ? active.value + 1 : 0;
    const matchAt = (from) => props.options.findIndex((option, index) => index >= from && String(option.label || '').toLowerCase().startsWith(search));
    const index = matchAt(start) >= 0 ? matchAt(start) : matchAt(0);
    if (index < 0) return;
    if (!open.value) openList();
    active.value = index;
    scrollActive();
}

function onKeydown(event) {
    if (props.disabled) return;
    const handled = ['ArrowDown', 'ArrowUp', 'Enter', ' ', 'Escape', 'Home', 'End'];
    if (handled.includes(event.key)) {
        if (!open.value) {
            if (event.key === 'Escape') return;
            event.preventDefault();
            event.stopPropagation();
            openList();
            if (event.key === 'Home') move(0);
            if (event.key === 'End') move(props.options.length - 1);
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        if (event.key === 'Escape') {
            close();
            return;
        }
        if (event.key === 'ArrowDown') move(active.value + 1);
        if (event.key === 'ArrowUp') move(active.value - 1);
        if (event.key === 'Home') move(0);
        if (event.key === 'End') move(props.options.length - 1);
        if (event.key === 'Enter' || event.key === ' ') {
            const option = props.options[active.value];
            if (option) choose(option);
        }
        return;
    }
    if (event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
        event.preventDefault();
        typeahead(event.key);
    }
}

function onBlur(event) {
    const next = event.relatedTarget;
    if (!root.value?.contains(next)) close();
}

function onDocumentPointer(event) {
    if (!root.value?.contains(event.target)) close();
}

watch(() => props.options.length, () => {
    if (active.value >= props.options.length) active.value = props.options.length - 1;
});

onMounted(() => document.addEventListener('pointerdown', onDocumentPointer));
onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', onDocumentPointer);
    clearTimeout(searchTimer);
});
</script>

<template>
    <div ref="root" class="custom-select" :class="{ open }">
        <button
            ref="trigger"
            type="button"
            class="custom-select-trigger focusable"
            :disabled="disabled"
            :aria-label="ariaLabel"
            aria-haspopup="listbox"
            :aria-expanded="open ? 'true' : 'false'"
            :aria-controls="listId"
            :aria-activedescendant="open && active >= 0 ? `${listId}-${active}` : undefined"
            @click="toggle"
            @keydown="onKeydown"
            @blur="onBlur"
        >
            <span class="custom-select-value">{{ selectedLabel }}</span>
            <span class="custom-select-caret" aria-hidden="true"></span>
        </button>
        <ul
            v-if="open"
            :id="listId"
            ref="list"
            class="custom-select-menu"
            :class="{ up: flip }"
            role="listbox"
            @mousedown.prevent
            @click.prevent
        >
            <li
                v-for="(option, index) in options"
                :id="`${listId}-${index}`"
                :key="`${option.value}-${index}`"
                class="custom-select-option"
                :class="{ 'is-selected': same(option.value, modelValue), 'is-active': index === active }"
                role="option"
                :aria-selected="same(option.value, modelValue) ? 'true' : 'false'"
                @mousedown.prevent
                @mouseenter="active = index"
                @click.prevent="choose(option)"
            >
                <span class="custom-select-check" aria-hidden="true">{{ same(option.value, modelValue) ? '✓' : '' }}</span>
                <span class="custom-select-option-label">{{ option.label }}</span>
            </li>
        </ul>
    </div>
</template>
