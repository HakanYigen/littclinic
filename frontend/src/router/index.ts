import { createRouter, createWebHistory } from 'vue-router'
import PanelLayout from '../layouts/PanelLayout.vue'
import { getToken } from '../services/api'
import { useAuthStore } from '../stores/auth'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    {
      path: '/login',
      name: 'login',
      component: () => import('../pages/LoginView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/',
      component: PanelLayout,
      meta: { requiresAuth: true },
      children: [
        {
          path: '',
          name: 'dashboard',
          component: () => import('../pages/DashboardView.vue'),
        },
        {
          path: 'hastalar',
          name: 'patients',
          component: () => import('../pages/PatientsView.vue'),
        },
        {
          path: 'hastalar/:id(\\d+)',
          name: 'patient-detail',
          component: () => import('../pages/PatientDetailView.vue'),
        },
        {
          path: 'katalog',
          name: 'catalog',
          component: () => import('../pages/CatalogView.vue'),
        },
        {
          path: 'randevular',
          name: 'appointments',
          component: () => import('../pages/CalendarView.vue'),
        },
        {
          path: 'ulasim',
          name: 'transport',
          component: () => import('../pages/TransportView.vue'),
        },
        {
          path: 'laboratuvar',
          name: 'laboratory',
          component: () => import('../pages/LaboratoryView.vue'),
        },
        {
          path: 'kasa',
          name: 'cash',
          component: () => import('../pages/CashView.vue'),
        },
        {
          path: 'puantaj',
          name: 'attendance',
          component: () => import('../pages/AttendanceView.vue'),
        },
        {
          path: 'bildirimler',
          name: 'notifications',
          component: () => import('../pages/NotificationsView.vue'),
          meta: { permission: 'notifications.logs.view' },
        },
        {
          path: 'cms',
          name: 'cms',
          component: () => import('../pages/CmsView.vue'),
        },
        {
          path: 'personel',
          name: 'staff',
          component: () => import('../pages/StaffView.vue'),
        },
        {
          path: 'personel/:id(\\d+)',
          name: 'staff-profile',
          component: () => import('../pages/StaffProfileView.vue'),
        },
        {
          path: 'maaslar',
          name: 'salaries',
          component: () => import('../pages/SalariesView.vue'),
          meta: { superAdmin: true },
        },
        {
          path: 'hesap',
          name: 'account',
          component: () => import('../pages/AccountView.vue'),
        },
        {
          path: 'kullanicilar',
          name: 'users',
          component: () => import('../pages/UsersView.vue'),
        },
      ],
    },
    {
      path: '/:pathMatch(.*)*',
      redirect: '/',
    },
  ],
})

router.beforeEach(async (to) => {
  const authenticated = Boolean(getToken())

  // Oturumu olmayan ziyaretçi kök adrese (/) gelince panele giriş ekranı
  // yerine kurumsal siteye (landing) yönlendirilir. Panel girişi "Panele
  // Giriş" bağlantısı (/login) veya doğrudan panel yollarıyla açılır.
  if (to.name === 'dashboard' && !authenticated) {
    window.location.replace('/site')
    return false
  }

  if (to.meta.requiresAuth && !authenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  if (to.meta.guestOnly && authenticated) {
    return { name: 'dashboard' }
  }

  // Belirli izin isteyen sayfalar (örn. /bildirimler): yetkisi olmayan
  // kullanıcı doğrudan adrese girse bile Genel Bakış'a yönlendirilir.
  const requiredPermission = typeof to.meta.permission === 'string' ? to.meta.permission : null

  if (requiredPermission && authenticated) {
    const auth = useAuthStore()

    if (!auth.user) {
      await auth.fetchMe().catch(() => null)
    }

    if (!auth.hasPermission(requiredPermission)) {
      return { name: 'dashboard' }
    }
  }

  // Maaşlar gibi yalnızca süper admin'e açık sayfalar.
  if (to.meta.superAdmin === true && authenticated) {
    const auth = useAuthStore()

    if (!auth.user) {
      await auth.fetchMe().catch(() => null)
    }

    if (!auth.isSuperAdmin) {
      return { name: 'dashboard' }
    }
  }
})

export default router
