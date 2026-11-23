<script setup>
import { ref, onMounted, onUnmounted } from 'vue'
import { Head } from '@inertiajs/vue3'
import Navbar from '@/Components/Navbar.vue'
import BackgroundVisuals from '@/Pages/Home/Partials/BackgroundVisuals.vue'
import HeroSection from '@/Pages/Home/Partials/HeroSection.vue'
import PricingSection from '@/Pages/Home/Partials/PricingSection.vue'
import PhilosophySection from '@/Pages/Home/Partials/PhilosophySection.vue'
import FaqSection from '@/Pages/Home/Partials/FaqSection.vue'
import ContactSection from '@/Pages/Home/Partials/ContactSection.vue'
import FooterSection from '@/Pages/Home/Partials/FooterSection.vue'
import DatasetSampleModal from '@/Pages/Home/Partials/DatasetSampleModal.vue'

defineProps({
  auth: Object,
  products: Array,
  roadmapItems: Array,
  sectionHeaders: Object,
  datasets: Array,
});

const isSampleModalOpen = ref(false)

const checkHashAndParams = () => {
  const params = new URLSearchParams(window.location.search)
  if (params.get('contact') === 'true' || window.location.hash === '#contact' || window.location.hash === '#enquire') {
    //Go to page location
  }
}

onMounted(() => {
  // Add body class for scroll snapping
  document.body.classList.add('home-page-active')
  document.documentElement.classList.add('home-page-active')

  // Check URL params/hash for contact modal
  checkHashAndParams()
  window.addEventListener('hashchange', checkHashAndParams)
})

onUnmounted(() => {
  document.body.classList.remove('home-page-active')
  document.documentElement.classList.remove('home-page-active')
  window.removeEventListener('hashchange', checkHashAndParams)
})
</script>

<template>

  <Head title="Digital & AI Advisory, Cloud Engineering, Analytics & Automation | 8OHM">
    <link rel="canonical" head-key="canonical" href="https://8ohm.co.za" />
    <component :is="'script'" type="application/ld+json">
      {
      "@context": "https://schema.org",
      "@graph": [
      {
      "@type": "Organization",
      "@id": "https://8ohm.co.za/#organization",
      "name": "8OHM Technologies",
      "url": "https://8ohm.co.za",
      "logo": "https://8ohm.co.za/assets/images/8OHM_Logo.webp",
      "description": "Provider of Digital & AI Advisory, Data Analytics & Digital Marketing, Software & Cloud Engineering, and Productivity Automation services, alongside flagship in-house data products.",
      "sameAs": [
      "https://github.com/8OHM-Technologies"
      ]
      },
      {
      "@type": "WebSite",
      "@id": "https://8ohm.co.za/#website",
      "url": "https://8ohm.co.za",
      "name": "8OHM",
      "publisher": {
      "@id": "https://8ohm.co.za/#organization"
      }
      },
      {
      "@type": "FAQPage",
      "mainEntity": [
      {
      "@type": "Question",
      "name": "What services does 8OHM provide?",
      "acceptedAnswer": {
      "@type": "Answer",
      "text": "8OHM provides end-to-end technology solutions across four core disciplines: Digital & AI Advisory, Data Analytics & Digital Marketing, Software & Cloud Engineering, and Productivity & Automation. In addition, we develop in-house data products like our flagship South African Legal Analytics platform."
      }
      },
      {
      "@type": "Question",
      "name": "What is the 8OHM Legal Analytics platform?",
      "acceptedAnswer": {
      "@type": "Answer",
      "text": "8OHM Legal Analytics is our flagship in-house product, built from the ground up using our team's engineering, automation, and analytics expertise. It sanitizes, structures, and enriches millions of South African public legal and labour records, delivering free public search, developer REST APIs, and an interactive intelligence dashboard."
      }
      },
      {
      "@type": "Question",
      "name": "How does your Digital & AI Advisory engagement work?",
      "acceptedAnswer": {
      "@type": "Answer",
      "text": "We partner with executive and engineering teams to evaluate AI readiness, identify high-ROI use cases, select the best foundation models (cloud vs. sovereign on-premise LLMs like Llama or Qwen), and deploy production-ready AI systems with strict privacy, governance, and POPIA safeguards."
      }
      },
      {
      "@type": "Question",
      "name": "Can you build custom cloud software, data pipelines, and automations for our company?",
      "acceptedAnswer": {
      "@type": "Answer",
      "text": "Yes. Beyond our standard services, our engineering team designs and deploys bespoke web applications, high-throughput APIs, cloud infrastructure, automated ETL extraction pipelines, and robotic process automations (RPA) tailored to your exact industry workflows."
      }
      },
      {
      "@type": "Question",
      "name": "How do you ensure data privacy and POPIA compliance?",
      "acceptedAnswer": {
      "@type": "Answer",
      "text": "Security and compliance are engineered into everything we build. Whether deploying sovereign on-premise AI models, automating proprietary workflows, or processing public legal records, we enforce rigorous data sanitization, encryption, access controls, and strict compliance with the Protection of Personal Information Act (POPIA)."
      }
      }
      ]
      }
      ]
      }
    </component>
  </Head>

  <div class="home-page-container">
    <BackgroundVisuals />

    <Navbar :auth="auth" />

    <main>
      <HeroSection :roadmap-items="roadmapItems" @open-modal="isSampleModalOpen = true" />

      <PricingSection :products="products" :section-headers="sectionHeaders" />

      <PhilosophySection :section-headers="sectionHeaders" />

      <!-- <OhmBaseSection :section-headers="sectionHeaders" /> -->

      <FaqSection :section-headers="sectionHeaders" />

      <ContactSection :section-headers="sectionHeaders" />
    </main>

    <FooterSection />

    <DatasetSampleModal :show="isSampleModalOpen" :datasets="datasets" @close="isSampleModalOpen = false" />
  </div>
</template>

<style scoped>
.home-page-container {
  font-family: var(--font-body);
  background-color: var(--color-bg);
  color: var(--color-text-primary);
  line-height: 1.6;
  overflow-x: hidden;
  -webkit-font-smoothing: antialiased;
  min-height: 100vh;

  /* Fallback definitions for local variables */
  --bg-secondary: rgba(255, 255, 255, 0.02);
  --bg-tertiary: rgba(255, 255, 255, 0.04);
  --border-color: rgba(255, 255, 255, 0.08);
  --text-primary: var(--color-text-primary, #f0f0f5);
}

.home-page-container,
.home-page-container *,
.home-page-container *::before,
.home-page-container *::after {
  box-sizing: border-box;
}

:global(html.home-page-active) {
  overflow-y: scroll;
}

:global(html.home-page-active),
:global(body.home-page-active) {
  scroll-snap-type: y proximity;
  scroll-padding-top: 100px;
}
</style>
