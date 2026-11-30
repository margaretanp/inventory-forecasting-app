<script setup>
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { Search, ChevronDown, Check, X } from 'lucide-vue-next'

const props = defineProps({
  modelValue: {
    type: [String, Number, null],
    default: null,
  },
  options: {
    type: Array,
    default: () => [],
  },
  placeholder: {
    type: String,
    default: 'Pilih opsi...',
  },
  searchPlaceholder: {
    type: String,
    default: 'Ketik untuk mencari...',
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  emptyText: {
    type: String,
    default: 'Data tidak ditemukan',
  },
  hasError: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update:modelValue', 'change'])

const rootRef = ref(null)
const searchInputRef = ref(null)
const isOpen = ref(false)
const searchQuery = ref('')
const activeIndex = ref(-1)

const selectedOption = computed(() => {
  if (props.modelValue === null || props.modelValue === undefined || props.modelValue === '') {
    return null
  }
  return props.options.find((opt) => String(opt.value) === String(props.modelValue)) || null
})

const filteredOptions = computed(() => {
  const q = searchQuery.value.trim().toLowerCase()
  if (!q) return props.options
  return props.options.filter((opt) => {
    const label = opt.label ? String(opt.label).toLowerCase() : ''
    const sublabel = opt.sublabel ? String(opt.sublabel).toLowerCase() : ''
    const badge = opt.badge ? String(opt.badge).toLowerCase() : ''
    const searchExtra = opt.searchText ? String(opt.searchText).toLowerCase() : ''
    return label.includes(q) || sublabel.includes(q) || badge.includes(q) || searchExtra.includes(q)
  })
})

const isSelected = (val) => {
  if (props.modelValue === null || props.modelValue === undefined || props.modelValue === '') {
    return val === null || val === undefined || val === ''
  }
  return String(props.modelValue) === String(val)
}

const getStatusDotClass = (status) => {
  switch (status) {
    case 'critical':
      return 'bg-rose-500 ring-2 ring-rose-100'
    case 'warning':
      return 'bg-amber-500 ring-2 ring-amber-100'
    case 'safe':
      return 'bg-emerald-500 ring-2 ring-emerald-100'
    default:
      return 'bg-slate-400'
  }
}

const scrollActiveIntoView = () => {
  nextTick(() => {
    const active = filteredOptions.value[activeIndex.value]
    if (!active) return
    const el = document.getElementById(`select-opt-${active.value}`)
    if (el) {
      el.scrollIntoView({ block: 'nearest' })
    }
  })
}

const open = () => {
  if (props.disabled) return
  isOpen.value = true
  searchQuery.value = ''
  const currentIdx = filteredOptions.value.findIndex((opt) => isSelected(opt.value))
  activeIndex.value = currentIdx >= 0 ? currentIdx : 0
  nextTick(() => {
    searchInputRef.value?.focus()
    scrollActiveIntoView()
  })
}

const close = () => {
  isOpen.value = false
  searchQuery.value = ''
  activeIndex.value = -1
}

const toggle = () => {
  if (isOpen.value) {
    close()
  } else {
    open()
  }
}

const selectOption = (opt) => {
  emit('update:modelValue', opt.value)
  emit('change', opt.value)
  close()
}

const clearSearch = () => {
  searchQuery.value = ''
  activeIndex.value = 0
  nextTick(() => {
    searchInputRef.value?.focus()
  })
}

const onArrowDown = () => {
  if (!isOpen.value) {
    open()
    return
  }
  if (filteredOptions.value.length === 0) return
  activeIndex.value = (activeIndex.value + 1) % filteredOptions.value.length
  scrollActiveIntoView()
}

const onArrowUp = () => {
  if (!isOpen.value) {
    open()
    return
  }
  if (filteredOptions.value.length === 0) return
  activeIndex.value = (activeIndex.value - 1 + filteredOptions.value.length) % filteredOptions.value.length
  scrollActiveIntoView()
}

const onEnter = () => {
  if (!isOpen.value) {
    open()
    return
  }
  if (activeIndex.value >= 0 && activeIndex.value < filteredOptions.value.length) {
    selectOption(filteredOptions.value[activeIndex.value])
  }
}

watch(searchQuery, () => {
  activeIndex.value = filteredOptions.value.length > 0 ? 0 : -1
})

const onDocumentClick = (e) => {
  if (rootRef.value && !rootRef.value.contains(e.target)) {
    close()
  }
}

onMounted(() => {
  document.addEventListener('click', onDocumentClick)
})

onUnmounted(() => {
  document.removeEventListener('click', onDocumentClick)
})
</script>

<template>
  <div
    ref="rootRef"
    class="relative w-full"
    @keydown.down.prevent="onArrowDown"
    @keydown.up.prevent="onArrowUp"
    @keydown.enter.prevent="onEnter"
    @keydown.esc.prevent="close"
  >
    <!-- Trigger Button -->
    <button
      type="button"
      :disabled="disabled"
      @click="toggle"
      class="w-full flex items-center justify-between gap-2 rounded-xl border px-3.5 py-2.5 text-xs sm:text-sm text-left transition select-none cursor-pointer focus:outline-none focus:ring-2"
      :class="[
        disabled
          ? 'bg-slate-100/80 border-slate-200 text-slate-400 cursor-not-allowed'
          : hasError
            ? 'border-rose-400 bg-rose-50/30 text-slate-800 focus:border-rose-500 focus:ring-rose-500/20'
            : isOpen
              ? 'border-emerald-500 bg-white ring-2 ring-emerald-500/20 text-slate-800'
              : 'border-slate-200 bg-slate-50/80 text-slate-800 hover:border-slate-300 focus:border-emerald-500 focus:bg-white focus:ring-emerald-500/20 shadow-2xs'
      ]"
    >
      <!-- Left Content: statusDot, label, sublabel -->
      <div class="flex items-center gap-2 min-w-0 flex-1">
        <span
          v-if="selectedOption?.statusDot"
          class="w-2 h-2 rounded-full shrink-0"
          :class="getStatusDotClass(selectedOption.statusDot)"
        ></span>

        <span
          v-if="selectedOption"
          class="truncate font-medium text-slate-800"
        >
          {{ selectedOption.label }}
        </span>

        <span
          v-else
          class="truncate text-slate-400 font-normal"
        >
          {{ placeholder }}
        </span>

        <span
          v-if="selectedOption?.sublabel"
          class="truncate text-xs text-slate-400 hidden sm:inline"
        >
          {{ selectedOption.sublabel }}
        </span>
      </div>

      <!-- Right Content: badge, chevron -->
      <div class="flex items-center gap-2 shrink-0">
        <span
          v-if="selectedOption?.badge"
          class="font-mono text-[10px] px-1.5 py-0.5 rounded-md border border-slate-200 bg-slate-100/90 text-slate-600 shrink-0"
        >
          {{ selectedOption.badge }}
        </span>

        <ChevronDown
          class="w-4 h-4 text-slate-400 transition-transform duration-200"
          :class="{ 'rotate-180 text-emerald-600': isOpen }"
        />
      </div>
    </button>

    <!-- Dropdown Panel -->
    <transition
      enter-active-class="transition duration-150 ease-out"
      enter-from-class="transform scale-95 opacity-0 -translate-y-1"
      enter-to-class="transform scale-100 opacity-100 translate-y-0"
      leave-active-class="transition duration-100 ease-in"
      leave-from-class="transform scale-100 opacity-100 translate-y-0"
      leave-to-class="transform scale-95 opacity-0 -translate-y-1"
    >
      <div
        v-if="isOpen"
        class="absolute left-0 right-0 z-50 mt-1.5 max-h-60 overflow-y-auto rounded-2xl border border-slate-200/90 bg-white p-1.5 shadow-xl focus:outline-none"
        role="listbox"
      >
        <!-- Search Input Bar at top of panel -->
        <div class="sticky top-0 bg-white pt-0.5 pb-1 z-10">
          <div class="relative flex items-center px-2.5 py-1.5 bg-slate-50 border border-slate-200 rounded-xl focus-within:border-emerald-500 focus-within:bg-white focus-within:ring-2 focus-within:ring-emerald-500/20 transition">
            <Search class="w-3.5 h-3.5 text-slate-400 mr-2 shrink-0" />
            <input
              ref="searchInputRef"
              v-model="searchQuery"
              type="text"
              :placeholder="searchPlaceholder"
              class="w-full bg-transparent text-xs sm:text-sm text-slate-800 placeholder-slate-400 focus:outline-none"
              @keydown.stop
              @keydown.down.prevent="onArrowDown"
              @keydown.up.prevent="onArrowUp"
              @keydown.enter.prevent="onEnter"
              @keydown.esc.prevent="close"
            />
            <button
              v-if="searchQuery"
              type="button"
              @click.stop="clearSearch"
              class="p-0.5 text-slate-400 hover:text-slate-600 rounded ml-1 shrink-0"
              title="Reset pencarian"
            >
              <X class="w-3.5 h-3.5" />
            </button>
          </div>
        </div>

        <!-- Empty State -->
        <div
          v-if="filteredOptions.length === 0"
          class="py-6 px-4 text-center text-xs text-slate-400"
        >
          {{ emptyText }}
        </div>

        <!-- Options List -->
        <div
          v-else
          v-for="(opt, idx) in filteredOptions"
          :key="opt.value"
          :id="`select-opt-${opt.value}`"
          role="option"
          :aria-selected="isSelected(opt.value)"
          @click="selectOption(opt)"
          @mouseenter="activeIndex = idx"
          class="flex items-center justify-between gap-2 px-3 py-2 text-xs sm:text-sm rounded-xl cursor-pointer transition-colors"
          :class="[
            isSelected(opt.value)
              ? 'bg-emerald-50 text-emerald-800 font-medium'
              : activeIndex === idx
                ? 'bg-slate-50 text-slate-800'
                : 'text-slate-700 hover:bg-slate-50/80'
          ]"
        >
          <!-- Left: statusDot + label + sublabel -->
          <div class="flex items-center gap-2 min-w-0 flex-1">
            <span
              v-if="opt.statusDot"
              class="w-2 h-2 rounded-full shrink-0"
              :class="getStatusDotClass(opt.statusDot)"
            ></span>

            <span class="truncate font-medium">
              {{ opt.label }}
            </span>

            <span v-if="opt.sublabel" class="text-xs text-slate-400 truncate">
              {{ opt.sublabel }}
            </span>
          </div>

          <!-- Right: badge + Check icon -->
          <div class="flex items-center gap-1.5 shrink-0">
            <span
              v-if="opt.badge"
              class="font-mono text-[10px] px-1.5 py-0.5 rounded-md border text-slate-500 bg-slate-50 border-slate-200/80"
              :class="isSelected(opt.value) ? 'border-emerald-200 bg-emerald-100/60 text-emerald-800' : ''"
            >
              {{ opt.badge }}
            </span>

            <Check
              v-if="isSelected(opt.value)"
              class="w-4 h-4 text-emerald-600 shrink-0"
            />
            <span v-else class="w-4 h-4 shrink-0"></span>
          </div>
        </div>
      </div>
    </transition>
  </div>
</template>
