<script setup lang="ts">
import MButton from './MButton.vue'
import MModal from './MModal.vue'
import MInput from './MInput.vue'
import { closeDialog, dialogState } from '../../composables/useDialog'
</script>

<template>
  <MModal :open="dialogState.open" :title="dialogState.title" top @close="closeDialog(false)">
    <p class="whitespace-pre-line text-body-md leading-6 text-steel">{{ dialogState.message }}</p>
    <MInput
      v-if="dialogState.kind === 'prompt'"
      v-model="dialogState.value"
      class="mt-4"
      label="Gerekçe"
      :placeholder="dialogState.placeholder"
      autofocus
    />
    <template #footer>
      <div class="flex justify-end gap-3">
        <MButton v-if="dialogState.kind !== 'alert'" variant="secondary" @click="closeDialog(false)">Vazgeç</MButton>
        <MButton variant="primary" @click="closeDialog(dialogState.kind === 'prompt' ? dialogState.value : true)">
          {{ dialogState.kind === 'alert' ? 'Tamam' : 'Devam et' }}
        </MButton>
      </div>
    </template>
  </MModal>
</template>
