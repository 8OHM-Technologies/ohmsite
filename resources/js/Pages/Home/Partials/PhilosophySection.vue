<script setup>
import { ref, onMounted } from 'vue'

const props = defineProps({
  sectionHeaders: {
    type: Object,
    default: () => ({})
  }
})

const root = ref(null)

const sectionHeader = (field) => {
  const defaults = {
    eyebrow: 'Why 8OHM?',
    title: 'Our Core Philosophy',
    subtitle: 'Strategic advisory, software craftsmanship, absolute data sovereignty, and pragmatic execution.',
  };
  return props.sectionHeaders?.philosophy?.[field] || defaults[field] || '';
};

onMounted(() => {
  // Setup Reveal Intersection Observer
  const observer = new IntersectionObserver((entries, obs) => {
    entries.forEach((entry, index) => {
      if (entry.isIntersecting) {
        setTimeout(() => {
          entry.target.classList.add('revealed')
        }, index * 80)
        obs.unobserve(entry.target)
      }
    })
  }, { threshold: 0.1 })

  root.value?.querySelectorAll('.reveal-item').forEach((item) => {
    observer.observe(item)
  })
})
</script>

<template>
  <div ref="root">
    <section class="features-section container reveal-item" id="philosophy" aria-label="Our Philosophy">
      <div class="section-header">
        <div class="eyebrow-badge">
          <span class="eyebrow-dot"></span>
          <span class="eyebrow-text">{{ sectionHeader('eyebrow') }}</span>
        </div>
        <h2 class="section-title">{{ sectionHeader('title') }}</h2>
        <p class="section-subtitle">
          {{ sectionHeader('subtitle') }}
        </p>
      </div>
      <div class="bento-grid">

        <div class="bezel-card-outer col-span-6 reveal-item">
          <div class="bezel-card-inner">
            <h4 class="card-title-small">
              <i class="ph-light ph-brain"></i>
              Pragmatic Intelligence & Advisory
            </h4>
            <p class="card-desc-small">
              We cut through the noise of artificial intelligence to deliver tangible enterprise value. We prioritize sovereign, local-first LLMs and privacy-respecting architectures, ensuring your intelligence layer remains resilient, compliant, and deeply integrated with your operational reality.
            </p>
          </div>
        </div>

        <div class="bezel-card-outer col-span-6 reveal-item">
          <div class="bezel-card-inner">
            <h4 class="card-title-small">
              <i class="ph-light ph-cloud-check"></i>
              Software & Cloud Craftsmanship
            </h4>
            <p class="card-desc-small">
              Modern digital systems must be resilient, maintainable, and built for high availability. We craft clean APIs, reactive cloud architectures, and robust microservices that eliminate vendor lock-in, streamline deployment pipelines, and scale reliably under peak workloads.
            </p>
          </div>
        </div>

        <div class="bezel-card-outer col-span-6 reveal-item">
          <div class="bezel-card-inner">
            <h4 class="card-title-small">
              <i class="ph-light ph-chart-polar"></i>
              Actionable Data & Growth Velocity
            </h4>
            <p class="card-desc-small">
              Data sitting idle in isolated silos is overhead; connected data is competitive leverage. We bridge the gap between analytics, executive business intelligence, and digital marketing, transforming fragmented customer touchpoints into automated, revenue-driving insights.
            </p>
          </div>
        </div>

        <div class="bezel-card-outer col-span-6 reveal-item">
          <div class="bezel-card-inner">
            <h4 class="card-title-small">
              <i class="ph-light ph-lightning"></i>
              Operational Autonomy & Automation
            </h4>
            <p class="card-desc-small">
              Progress shouldn't require operational friction. We engineer intelligent workflow automations and automated ETL data ingestion pipelines that install smoothly alongside your existing tools, eliminating repetitive manual bottlenecks and empowering your team to focus on strategic execution.
            </p>
          </div>
        </div>
      </div>
    </section>
  </div>
</template>

<style scoped>
.container {
  max-width: 1400px;
  margin: 0 auto;
  padding: 0 24px;
  width: 100%;
}

.section-header {
  text-align: center;
  display: flex;
  flex-direction: column;
  align-items: center;
}

.section-title {
  font-family: var(--font-display);
  font-size: 2.5rem;
  color: var(--color-text-primary);
  margin-top: 16px;
  font-weight: 800;
}

.section-subtitle {
  color: var(--color-text-secondary);
  max-width: 800px;
  margin: 8px auto 0;
}

.eyebrow-badge {
  background: rgba(255, 136, 0, 0.06);
  border: 1px solid rgba(255, 136, 0, 0.15);
  padding: 6px 16px;
  border-radius: 100px;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 0;
}

.eyebrow-dot {
  width: 5px;
  height: 5px;
  background: var(--color-accent-primary);
  border-radius: 50%;
}

.eyebrow-text {
  font-size: 0.7rem;
  font-weight: 700;
  color: var(--color-accent-primary);
  letter-spacing: 2px;
  text-transform: uppercase;
}

/* --- Bento Grid Layout --- */
.features-section {
  position: relative;
  z-index: 10;
  padding: 2rem 1rem;
  height: 100%;
  width: 100%;
  scroll-snap-align: start;
  scroll-snap-stop: always;
}

.bento-grid {
  display: grid;
  grid-template-columns: repeat(12, 1fr);
  gap: 24px;
  margin-top: 2rem;
}

.col-span-6 {
  grid-column: span 6;
}

.bezel-card-outer {
  background: var(--color-surface-outer);
  border: 1px solid var(--color-border-outer);
  padding: 6px;
  border-radius: 28px;
  transition: all 0.6s var(--ease-premium);
  display: flex;
}

.bezel-card-outer:hover {
  transform: translateY(-8px);
  background: rgba(255, 255, 255, 0.03);
  border-color: rgba(255, 136, 0, 0.25);
  box-shadow: 0 25px 50px rgba(0, 0, 0, 0.6), 0 0 50px rgba(255, 136, 0, 0.04);
}

.bezel-card-inner {
  background: var(--color-surface-inner);
  border-radius: 22px;
  border: 1px solid var(--color-border-inner);
  padding: 20px;
  width: 100%;
  display: flex;
  flex-direction: column;
  box-shadow: inset 0 1px 1px rgba(255, 255, 255, 0.06);
  position: relative;
  overflow: hidden;
}

.card-title-small {
  font-family: var(--font-display);
  font-size: 1.2rem;
  font-weight: 700;
  color: var(--color-text-primary);
  margin-bottom: 12px;
  display: flex;
  gap: 10px;
  align-items: center;
}

.card-title-small i {
  color: var(--color-accent-primary);
  font-size: 1.4rem;
}

.card-desc-small {
  font-size: 0.9rem;
  color: var(--color-text-secondary);
  line-height: 1.6;
}

/* --- Scroll Reveal Animations --- */
.reveal-item {
  opacity: 0;
  transform: translateY(32px);
  transition: opacity 1.2s var(--ease-premium, cubic-bezier(0.16, 1, 0.3, 1)), transform 1.2s var(--ease-premium, cubic-bezier(0.16, 1, 0.3, 1)), filter 1.2s var(--ease-premium, cubic-bezier(0.16, 1, 0.3, 1));
  filter: blur(8px);
  will-change: transform, opacity, filter;
}

.reveal-item.revealed {
  opacity: 1;
  transform: translateY(0);
  filter: blur(0);
}

@media (max-width: 768px) {
  .features-section {
    height: auto;
    min-height: auto;
    scroll-snap-align: none;
    scroll-snap-stop: normal;
  }

  .bento-grid {
    grid-template-columns: 1fr;
    gap: 16px;
  }

  .col-span-6 {
    grid-column: span 1 !important;
  }
}

@media (prefers-reduced-motion: reduce) {
  .reveal-item {
    opacity: 1 !important;
    transform: none !important;
    filter: none !important;
    transition: none !important;
  }
}
</style>
