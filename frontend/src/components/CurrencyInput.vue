<script setup>
import { ref, watch, nextTick } from 'vue';

const props = defineProps({
  modelValue: {
    type: [Number, String, null],
    default: '',
  },
  placeholder: {
    type: String,
    default: 'Contoh: 125.000',
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  hasError: {
    type: Boolean,
    default: false,
  },
  inputClass: {
    type: String,
    default: '',
  },
});

const emit = defineEmits(['update:modelValue']);

const inputRef = ref(null);
const displayValue = ref('');
const isFocused = ref(false);

/**
 * Format string digit murni dengan pemisah ribuan titik (contoh: "123000" -> "123.000").
 */
const formatDots = (digits) => {
  if (!digits) return '';
  const normalized = digits.replace(/^0+(?=\d)/, '');
  return normalized.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
};

/**
 * Hitung posisi kursor baru berdasarkan jumlah digit yang berada di sebelah kiri kursor.
 */
const getCursorPosition = (formatted, targetDigitsBeforeCursor) => {
  if (targetDigitsBeforeCursor <= 0) return 0;
  let digitCount = 0;
  for (let i = 0; i < formatted.length; i += 1) {
    if (/\d/.test(formatted[i])) {
      digitCount += 1;
      if (digitCount === targetDigitsBeforeCursor) {
        return i + 1;
      }
    }
  }
  return formatted.length;
};

watch(
  () => props.modelValue,
  (newVal) => {
    if (newVal === null || newVal === undefined || newVal === '') {
      displayValue.value = '';
      return;
    }

    const numericVal = Math.max(0, Math.round(Number(newVal) || 0));
    const currentDigits = displayValue.value.replace(/\D/g, '');
    const currentNum = currentDigits === '' ? null : Number(currentDigits);

    if (isFocused.value && currentDigits === '' && numericVal === 0) {
      return;
    }

    if (currentNum !== numericVal || !displayValue.value) {
      displayValue.value = formatDots(String(numericVal));
    }
  },
  { immediate: true }
);

const applyFormattedDigits = (digits, targetDigitsBeforeCursor) => {
  const normalized = digits.replace(/^0+(?=\d)/, '');
  const formatted = formatDots(normalized);

  displayValue.value = formatted;
  if (inputRef.value) {
    inputRef.value.value = formatted;
  }

  emit('update:modelValue', normalized === '' ? 0 : Number(normalized));

  nextTick(() => {
    if (!inputRef.value) return;
    const clampedDigitsCount = Math.min(targetDigitsBeforeCursor, normalized.length);
    const nextPos = getCursorPosition(formatted, clampedDigitsCount);
    inputRef.value.setSelectionRange(nextPos, nextPos);
  });
};

const handleInput = (event) => {
  const el = event.target;
  const raw = el.value;
  const selectionStart = el.selectionStart ?? raw.length;
  const digitsBeforeCursor = raw.slice(0, selectionStart).replace(/\D/g, '').length;
  const digits = raw.replace(/\D/g, '');

  if (digits === '') {
    displayValue.value = '';
    el.value = '';
    emit('update:modelValue', 0);
    return;
  }

  applyFormattedDigits(digits, digitsBeforeCursor);
};

const handleKeydown = (event) => {
  const el = event.target;
  const start = el.selectionStart;
  const end = el.selectionEnd;

  if (start === null || end === null || start !== end) return;

  const val = el.value;

  // Jika Backspace ditekan tepat setelah titik, hapus digit sebelum titik tersebut
  if (event.key === 'Backspace' && start > 1 && val[start - 1] === '.') {
    event.preventDefault();
    const digitsBefore = val.slice(0, start - 1).replace(/\D/g, '').length;
    const nextRaw = val.slice(0, start - 2) + val.slice(start);
    const nextDigits = nextRaw.replace(/\D/g, '');
    applyFormattedDigits(nextDigits, Math.max(0, digitsBefore - 1));
    return;
  }

  // Jika Delete ditekan tepat sebelum titik, hapus digit setelah titik tersebut
  if (event.key === 'Delete' && start < val.length - 1 && val[start] === '.') {
    event.preventDefault();
    const digitsBefore = val.slice(0, start).replace(/\D/g, '').length;
    const nextRaw = val.slice(0, start) + val.slice(start + 2);
    const nextDigits = nextRaw.replace(/\D/g, '');
    applyFormattedDigits(nextDigits, digitsBefore);
  }
};

const handleFocus = () => {
  isFocused.value = true;
};

const handleBlur = () => {
  isFocused.value = false;
  if (displayValue.value !== '') {
    const digits = displayValue.value.replace(/\D/g, '');
    displayValue.value = formatDots(digits);
  }
};
</script>

<template>
  <input
    ref="inputRef"
    type="text"
    inputmode="numeric"
    autocomplete="off"
    :value="displayValue"
    :placeholder="placeholder"
    :disabled="disabled"
    @input="handleInput"
    @keydown="handleKeydown"
    @focus="handleFocus"
    @blur="handleBlur"
    :class="[
      'w-full px-3.5 py-2.5 bg-slate-50/80 border rounded-xl text-sm text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition tabular-nums',
      hasError ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200',
      disabled ? 'opacity-60 cursor-not-allowed bg-slate-100' : '',
      inputClass
    ]"
  />
</template>
