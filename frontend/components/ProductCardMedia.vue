<template>
  <div ref="root" class="relative overflow-hidden bg-gray-50 aspect-square">
    <!-- first (featured) image: always rendered, responsive CDN variants -->
    <img
      :src="src(0, 368)"
      :srcset="srcset0 || undefined"
      sizes="(max-width: 767px) 184px, 240px"
      @error="$event.target.src='/images/placeholder.svg'"
      :alt="product.name"
      class="pcm-slide absolute inset-0 w-full h-full object-cover group-hover:scale-105"
      :class="{ 'pcm-hide': multi && idx !== 0 }"
      loading="lazy"
      decoding="async"
    />
    <!-- other images: created only after the first hover / view, so nothing extra is downloaded for idle cards -->
    <template v-if="multi && activated">
      <img
        v-for="i in extraIdx" :key="i"
        :src="src(i, 368)"
        alt=""
        class="pcm-slide absolute inset-0 w-full h-full object-cover group-hover:scale-105"
        :class="{ 'pcm-hide': idx !== i }"
        decoding="async"
        @error="$event.target.remove()"
      />
    </template>

    <slot />

    <!-- slider dots (above the add-to-cart button) -->
    <div v-if="multi && !touch" class="pcm-dots" :style="{ bottom: dotsBottom + 'px' }" aria-hidden="true">
      <span v-for="(u, i) in urls" :key="i" class="pcm-dot" :class="{ 'pcm-act': running && idx === i }">
        <i v-if="running && idx === i" :key="`${i}-${tick}`" :style="{ animationDuration: slideMs + 'ms' }"></i>
      </span>
    </div>

    <!-- touch devices: small manual arrows (no autoplay, no dots) -->
    <template v-if="multi && touch">
      <button type="button" class="pcm-arrow pcm-prev" aria-label="Previous image" @click.prevent.stop="go(-1)">
        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg>
      </button>
      <button type="button" class="pcm-arrow pcm-next" aria-label="Next image" @click.prevent.stop="go(1)">
        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5l7 7-7 7"/></svg>
      </button>
    </template>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'

const props = defineProps({
  product:    { type: Object, required: true },
  dotsBottom: { type: Number, default: 48 },  // px from the bottom: just above the add-to-cart bar
  slideMs:    { type: Number, default: 3500 },
})

const root = ref(null)
const idx = ref(0)
const tick = ref(0)
const running = ref(false)
const activated = ref(false)
const touch = ref(false)   // phones/tablets: manual arrows instead of hover autoplay
let timer = null
let host = null

const urls = computed(() => {
  const list = Array.isArray(props.product.images) && props.product.images.length
    ? props.product.images
    : [props.product.image].filter(Boolean)
  return [...new Set(list)].slice(0, 5)
})
const multi = computed(() => urls.value.length > 1)
const extraIdx = computed(() => urls.value.map((_, i) => i).slice(1))

const CDN = 'https://cdn.adyabd.com/products/'
const cdn = (url, w) => url.startsWith(CDN)
  ? url.replace(CDN, `https://cdn.adyabd.com/cdn-cgi/image/width=${w},height=${w},fit=cover,quality=80,format=auto/products/`)
  : url
const src = (i, w) => urls.value[i] ? cdn(urls.value[i], w) : '/images/placeholder.svg'
const srcset0 = computed(() => urls.value[0]?.startsWith(CDN)
  ? [184, 276, 368].map(w => `${cdn(urls.value[0], w)} ${w}w`).join(', ')
  : '')

const go = (dir) => {
  activated.value = true
  idx.value = (idx.value + dir + urls.value.length) % urls.value.length
}

const start = () => {
  if (!multi.value || timer) return
  activated.value = true
  running.value = true
  idx.value = 0
  tick.value++
  timer = setInterval(() => { idx.value = (idx.value + 1) % urls.value.length; tick.value++ }, props.slideMs)
}
const stop = () => {
  clearInterval(timer); timer = null
  running.value = false
  idx.value = 0 // back to the featured image
}

onMounted(() => {
  if (!multi.value || !root.value) return
  if (window.matchMedia('(hover: none)').matches) {
    touch.value = true            // no autoplay on touch devices
    return
  }
  host = root.value.closest('.group') || root.value
  host.addEventListener('mouseenter', start)
  host.addEventListener('mouseleave', stop)
})
onBeforeUnmount(() => {
  clearInterval(timer)
  host?.removeEventListener('mouseenter', start)
  host?.removeEventListener('mouseleave', stop)
})
</script>

<style scoped>
.pcm-slide { transition: opacity .7s ease, transform .5s ease; opacity: 1; }
.pcm-slide.pcm-hide { opacity: 0; }
.pcm-dots {
  position: absolute; left: 0; right: 0; z-index: 5;
  display: flex; justify-content: center; gap: 4px;
  opacity: 0; transition: opacity .25s ease; pointer-events: none;
}
.group:hover .pcm-dots { opacity: 1; }
.pcm-arrow {
  position: absolute; top: 50%; transform: translateY(-50%); z-index: 6;
  width: 24px; height: 24px; border-radius: 9999px; border: 0; padding: 0;
  display: flex; align-items: center; justify-content: center;
  background: rgba(255, 255, 255, .85); color: #374151; box-shadow: 0 1px 3px rgba(0, 0, 0, .25);
  touch-action: manipulation; -webkit-tap-highlight-color: transparent;
}
.pcm-arrow:active { background: #fff; }
.pcm-prev { left: 6px; }
.pcm-next { right: 6px; }
.pcm-dot {
  position: relative; overflow: hidden; height: 4px; width: 4px; border-radius: 9999px;
  background: rgba(255, 255, 255, .6); box-shadow: 0 0 0 1px rgba(0, 0, 0, .12);
  transition: width .35s ease;
}
.pcm-dot.pcm-act { width: 18px; }
.pcm-dot i {
  position: absolute; inset: 0; background: #fff; transform-origin: left; transform: scaleX(0);
  animation: pcm-fill linear forwards;
}
@keyframes pcm-fill { to { transform: scaleX(1); } }
</style>
