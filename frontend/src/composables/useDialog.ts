import { reactive } from 'vue'

type DialogKind = 'alert' | 'confirm' | 'prompt'

interface DialogState {
  open: boolean
  kind: DialogKind
  title: string
  message: string
  value: string
  placeholder: string
  resolve: ((value: boolean | string | null) => void) | null
}

export const dialogState = reactive<DialogState>({
  open: false,
  kind: 'alert',
  title: 'Bilgilendirme',
  message: '',
  value: '',
  placeholder: '',
  resolve: null,
})

function openDialog(kind: DialogKind, message: string, title: string, placeholder = ''): Promise<boolean | string | null> {
  return new Promise((resolve) => {
    dialogState.kind = kind
    dialogState.title = title
    dialogState.message = message
    dialogState.value = ''
    dialogState.placeholder = placeholder
    dialogState.resolve = resolve
    dialogState.open = true
  })
}

export function closeDialog(result: boolean | string | null): void {
  const resolve = dialogState.resolve
  dialogState.open = false
  dialogState.resolve = null
  resolve?.(result)
}

export function useDialog() {
  return {
    alert(message: string, title = 'Bilgilendirme'): Promise<boolean | string | null> {
      return openDialog('alert', message, title)
    },
    confirm(message: string, title = 'Onay gerekiyor'): Promise<boolean | string | null> {
      return openDialog('confirm', message, title)
    },
    prompt(message: string, title = 'Bilgi girin', placeholder = ''): Promise<boolean | string | null> {
      return openDialog('prompt', message, title, placeholder)
    },
  }
}
