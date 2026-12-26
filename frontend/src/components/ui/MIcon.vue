<script setup lang="ts">
import { computed } from 'vue'
import {
  IconBell,
  IconCalendar,
  IconCar,
  IconCash,
  IconCircle,
  IconClock,
  IconFlask,
  IconLayoutDashboard,
  IconListDetails,
  IconLogout,
  IconMenu2,
  IconPlus,
  IconUserCircle,
  IconUserCog,
  IconUsers,
  IconWallet,
  IconWorld,
  IconX,
} from '@tabler/icons-vue'

export type IconName =
  | 'dashboard'
  | 'calendar'
  | 'users'
  | 'staff'
  | 'cash'
  | 'wallet'
  | 'clock'
  | 'logout'
  | 'menu'
  | 'plus'
  | 'x'
  | 'catalog'
  | 'car'
  | 'flask'
  | 'bell'
  | 'world'
  | 'user-cog'

const props = defineProps<{ name: IconName }>()

const icons = {
  dashboard: IconLayoutDashboard,
  calendar: IconCalendar,
  users: IconUsers,
  staff: IconUserCircle,
  cash: IconCash,
  wallet: IconWallet,
  clock: IconClock,
  logout: IconLogout,
  menu: IconMenu2,
  plus: IconPlus,
  x: IconX,
  catalog: IconListDetails,
  car: IconCar,
  flask: IconFlask,
  bell: IconBell,
  world: IconWorld,
  'user-cog': IconUserCog,
} as const

const icon = computed(() => icons[props.name] ?? IconCircle)
</script>

<template>
  <component :is="icon" size="20" stroke="1.8" aria-hidden="true" class="shrink-0" />
</template>
