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
    eyebrow: 'FAQs',
    title: 'Frequently Asked Questions',
    subtitle: '',
  };
  return props.sectionHeaders?.faq?.[field] || defaults[field] || '';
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
    <section class="faq-section container reveal-item" id="faq" aria-label="Technical FAQs">
      <div class="section-header">
        <div class="eyebrow-badge">
          <span class="eyebrow-dot"></span>
          <span class="eyebrow-text">{{ sectionHeader('eyebrow') }}</span>
        </div>
        <h2 class="section-title section-title-large">
          {{ sectionHeader('title') }}
        </h2>
      </div>

      <div class="bento-grid">
        <!-- Row 1 -->
        <div class="bezel-card-outer col-span-6 reveal-item">
          <div class="bezel-card-inner">
            <h4 class="card-title-small">
              <i class="ph-light ph-briefcase"></i>
              What services does 8OHM provide?
            </h4>
            <p class="faq-answer">
              8OHM provides end-to-end technology solutions across four core disciplines: Digital & AI Advisory, Data Analytics & Digital Marketing, Software & Cloud Engineering, and Productivity & Automation. In addition, we develop in-house enterprise data products like our flagship South African Legal Analytics platform.
            </p>
          </div>
        </div>
        <div class="bezel-card-outer col-span-6 reveal-item">
          <div class="bezel-card-inner">
            <h4 class="card-title-small">
              <i class="ph-light ph-scales"></i>
              What is the 8OHM Legal Analytics platform?
            </h4>
            <p class="faq-answer">
              8OHM Legal Analytics is our flagship in-house product, built from the ground up using our team's engineering, automation, and analytics expertise. It sanitizes, structures, and enriches millions of South African public legal and labour records, delivering free public search, developer REST APIs, and an interactive intelligence dashboard for legal and HR professionals.
            </p>
          </div>
        </div>

        <!-- Row 2 -->
        <div class="bezel-card-outer col-span-6 reveal-item">
          <div class="bezel-card-inner">
            <h4 class="card-title-small">
              <i class="ph-light ph-brain"></i>
              How does your Digital & AI Advisory engagement work?
            </h4>
            <p class="faq-answer">
              We partner with executive and engineering teams to evaluate AI readiness, identify high-ROI use cases, select the best foundation models (cloud vs. sovereign on-premise LLMs like Llama, Qwen, or DeepSeek), and deploy production-ready AI systems with strict privacy, governance, and POPIA safeguards.
            </p>
          </div>
        </div>
        <div class="bezel-card-outer col-span-6 reveal-item">
          <div class="bezel-card-inner">
            <h4 class="card-title-small">
              <i class="ph-light ph-gear-six"></i>
              Can you build custom cloud software, data pipelines, and automations for our company?
            </h4>
            <p class="faq-answer">
              Yes. Beyond our standard services, our engineering team designs and deploys bespoke web applications, high-throughput APIs, cloud infrastructure, automated ETL extraction pipelines, and robotic process automations (RPA) tailored to your exact industry workflows.
            </p>
          </div>
        </div>

        <!-- Row 3 -->
        <div class="bezel-card-outer col-span-6 reveal-item">
          <div class="bezel-card-inner">
            <h4 class="card-title-small">
              <i class="ph-light ph-shield-check"></i>
              How do you ensure data privacy and POPIA compliance?
            </h4>
            <p class="faq-answer">
              Security and compliance are engineered into everything we build. Whether deploying sovereign on-premise AI models, automating proprietary workflows, or processing public legal records, we enforce rigorous data sanitization, encryption, access controls, and strict compliance with the Protection of Personal Information Act (POPIA).
            </p>
          </div>
        </div>
        <div class="bezel-card-outer col-span-6 reveal-item">
          <div class="bezel-card-inner">
            <h4 class="card-title-small">
              <i class="ph-light ph-paper-plane-tilt"></i>
              How do we get started with an advisory or engineering project?
            </h4>
            <p class="faq-answer">
              Reach out to us via our contact form below or email us directly. We will evaluate your operational challenges, assess technical requirements, and deliver a clear, actionable architectural proposal and implementation roadmap.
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

.section-title-large {
  font-size: 3rem;
  line-height: 1.2;
  margin: 16px 0;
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

/* --- FAQ Grid --- */
.faq-section {
  height: 100%;
  width: 100%;
  padding-bottom: 2rem;
  scroll-snap-align: start;
  scroll-snap-stop: always;
}

.faq-answer {
  font-size: 0.9rem;
  color: var(--color-text-secondary);
  line-height: 1.6;
  padding-left: 10px;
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
  .faq-section {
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
