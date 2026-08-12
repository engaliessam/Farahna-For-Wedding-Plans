import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import i18n from './i18n'
import './style.css'

// Demo-stub action links (href="#") have no destination yet; stop them scrolling to top.
document.addEventListener('click', (e) => {
  const a = e.target.closest?.('a[href="#"]')
  if (a) e.preventDefault()
})

createApp(App)
  .use(createPinia())
  .use(router)
  .use(i18n)
  .mount('#app')
