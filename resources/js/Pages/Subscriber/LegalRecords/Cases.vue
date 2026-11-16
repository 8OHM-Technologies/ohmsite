<script setup lang="ts">
import { ref, computed, onMounted } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import SubscriberLayout from '@/Layouts/SubscriberLayout.vue';
import RecordDetailModal from './Components/RecordDetailModal.vue';
import axios from 'axios';
import {
  Scale,
  Search,
  Eye,
  RefreshCw,
  Database,
  LayoutGrid,
  List,
  ExternalLink,
  Users,
  BookOpen,
  Bookmark,
  Clock,
  Sparkles,
  Lock,
  ArrowRight,
  AlertCircle,
  AlertTriangle,
  CheckSquare,
  X,
  Loader2
} from 'lucide-vue-next';

import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Skeleton from 'primevue/skeleton';
import Paginator from 'primevue/paginator';
import type { DataTablePageEvent, DataTableSortEvent, DataTableFilterEvent } from 'primevue/datatable';

type DataTableLazyLoadEvent = DataTablePageEvent | DataTableSortEvent | DataTableFilterEvent;

interface AuthUser {
  id: number;
  role: string;
  is_subscribed?: boolean;
  has_pro_access?: boolean;
  first_name?: string;
  last_name?: string;
  email?: string;
}

interface FilterItem {
  target_name: string;
  vanity_name: string;
  target_type: string;
}

const props = defineProps<{
  filters: FilterItem[];
  initialTotal?: number;
}>();

// Dynamic Layout Selection based on User Role (Admin vs Subscriber)
const page = usePage();
const user = computed(() => (page.props.auth?.user as unknown as AuthUser | null) || null);
const isAdmin = computed(() => user.value && user.value.role === 'admin');
const isPro = computed(() => {
  if (isAdmin.value) return true;
  if (user.value?.is_subscribed || user.value?.has_pro_access) return true;
  return false;
});
const LayoutComponent = computed(() => isAdmin.value ? AdminLayout : SubscriberLayout);

interface RecordSummary {
  id: string;
  extracted_record_id?: string;
  source_table: string;
  record_type: string;
  document_date: string | null;
  judgment_date?: string | null;
  hearing_date?: string | null;
  court: string;
  case_number: string | null;
  title: string;
  source_url: string | null;
  applicant: string | null;
  respondent: string | null;
  subjects: string | null;
  outcome: string | null;
  summary: string | null;
  ratio_decidendi?: string | null;
  obiter_dicta?: string | null;
  order?: string | null;
  judges?: string[];
  precedents_count?: number;
  reportable?: boolean;
  duration_days?: number | null;
  court_location?: string | null;
  requires_human_review?: boolean;
  review_reason?: string | null;
}

const records = ref<RecordSummary[]>([]);
const selectedRecords = ref<RecordSummary[]>([]);
const totalRecords = ref(props.initialTotal || 0);
const detailCache = new Map<string, any>();
const loading = ref(false);
const batchReviewLoading = ref(false);
const batchSuccessMessage = ref('');
const getInitialUrlParam = (param: string): string => {
  if (typeof window === 'undefined') return '';
  const searchParams = new URLSearchParams(window.location.search);
  return searchParams.get(param) || '';
};

const searchQuery = ref(getInitialUrlParam('search'));
const selectedRecordType = ref(getInitialUrlParam('court'));
const viewMode = ref<'cards' | 'table'>('cards');

const detailModalVisible = ref(false);
const detailLoading = ref(false);
const selectedDetail = ref<any>(null);

let searchAbortController: AbortController | null = null;
let searchDebounceTimer: any = null;

const escapeHtml = (str: string): string => {
  return str
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
};

const escapeRegExp = (str: string): string => {
  return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
};

const highlightMatch = (text: string | null | undefined, query: string): string => {
  if (!text) return '';
  const cleanQuery = query?.trim();
  if (!cleanQuery) return escapeHtml(text);

  let tokens: string[] = [];
  if (cleanQuery.startsWith('"') && cleanQuery.endsWith('"') && cleanQuery.length > 2) {
    tokens = [cleanQuery.slice(1, -1).trim()];
  } else {
    tokens = cleanQuery
      .split(/\s+/)
      .map(t => t.trim())
      .filter(t => t.length >= 2);
  }

  if (tokens.length === 0) return escapeHtml(text);

  const pattern = new RegExp(`(${tokens.map(escapeRegExp).join('|')})`, 'gi');
  const parts = text.split(pattern);

  return parts
    .map((part) => {
      if (tokens.some(t => part.toLowerCase() === t.toLowerCase())) {
        return `<mark class="bg-primary/25 text-primary font-bold px-0.5 rounded">${escapeHtml(part)}</mark>`;
      }
      return escapeHtml(part);
    })
    .join('');
};

const updateUrlParams = () => {
  if (typeof window === 'undefined') return;
  const url = new URL(window.location.href);
  const q = searchQuery.value.trim();
  if (q) {
    url.searchParams.set('search', q);
  } else {
    url.searchParams.delete('search');
  }
  if (selectedRecordType.value) {
    url.searchParams.set('court', selectedRecordType.value);
  } else {
    url.searchParams.delete('court');
  }
  window.history.replaceState({}, '', url.toString());
};

const batchMarkForReview = async (requiresReview = true) => {
  if (!selectedRecords.value.length || batchReviewLoading.value) return;

  batchReviewLoading.value = true;
  batchSuccessMessage.value = '';
  const ids = selectedRecords.value.map(r => r.extracted_record_id || r.id);

  try {
    const response = await axios.post('/admin/legal-records/batch-human-review', {
      ids,
      requires_human_review: requiresReview,
      review_reason: 'Flagged via Cases table grid batch action by admin.'
    });

    // Update local records: if marked for human review, remove from the local records list
    const affectedIds = new Set(ids);
    ids.forEach(id => detailCache.delete(id));
    if (requiresReview) {
      records.value = records.value.filter(r => !affectedIds.has(r.id) && (!r.extracted_record_id || !affectedIds.has(r.extracted_record_id)));
      totalRecords.value = Math.max(0, totalRecords.value - affectedIds.size);
    } else {
      records.value.forEach(r => {
        if (affectedIds.has(r.id) || (r.extracted_record_id && affectedIds.has(r.extracted_record_id))) {
          r.requires_human_review = requiresReview;
        }
      });
    }

    batchSuccessMessage.value = response.data.message || `Successfully updated ${ids.length} record(s).`;
    selectedRecords.value = [];
    setTimeout(() => {
      batchSuccessMessage.value = '';
    }, 4000);
  } catch (error) {
    console.error('Failed to batch mark records for human review:', error);
  } finally {
    batchReviewLoading.value = false;
  }
};

const handleReviewUpdated = (payload: { id: string; requires_human_review: boolean }) => {
  detailCache.delete(payload.id);
  if (payload.requires_human_review) {
    // If marked for human review, immediately remove from the frontend Case Law list
    records.value = records.value.filter(r => r.id !== payload.id && r.extracted_record_id !== payload.id);
    totalRecords.value = Math.max(0, totalRecords.value - 1);
  } else {
    const match = records.value.find(r => r.id === payload.id || r.extracted_record_id === payload.id);
    if (match) {
      match.requires_human_review = payload.requires_human_review;
    }
  }
};

const lazyParams = ref<{
  first: number;
  rows: number;
  sortField: string;
  sortOrder: number;
}>({
  first: 0,
  rows: 25,
  sortField: 'document_date',
  sortOrder: -1
});

const loadLazyRecords = async (event?: Partial<DataTableLazyLoadEvent> | { page: number; first: number; rows: number }) => {
  if (event) {
    if (event.first !== undefined) lazyParams.value.first = event.first;
    if (event.rows !== undefined) lazyParams.value.rows = event.rows;
    if ('sortField' in event && event.sortField !== undefined) lazyParams.value.sortField = event.sortField as string;
    if ('sortOrder' in event && event.sortOrder !== undefined) lazyParams.value.sortOrder = event.sortOrder as number;
  }

  const first = lazyParams.value.first || 0;
  const rows = lazyParams.value.rows || 25;
  const sortField = lazyParams.value.sortField || 'document_date';
  const sortOrder = lazyParams.value.sortOrder ?? -1;

  if (searchAbortController) {
    searchAbortController.abort();
  }
  searchAbortController = new AbortController();
  const currentController = searchAbortController;

  loading.value = true;
  updateUrlParams();

  try {
    const response = await axios.get('/legal-records/data', {
      params: {
        offset: first,
        limit: rows,
        category: 'cases',
        search: searchQuery.value.trim(),
        record_type: selectedRecordType.value,
        sort_field: sortField,
        sort_order: sortOrder
      },
      signal: currentController.signal
    });

    if (!currentController.signal.aborted) {
      records.value = response.data.records;
      totalRecords.value = response.data.total;
    }
  } catch (error: any) {
    if (axios.isCancel(error) || error?.name === 'CanceledError' || error?.code === 'ERR_CANCELED' || currentController.signal.aborted) {
      return;
    }
    console.error('Failed to fetch case law records:', error);
  } finally {
    if (searchAbortController === currentController) {
      loading.value = false;
    }
  }
};

const onLazy = (event: DataTableLazyLoadEvent) => {
  loadLazyRecords(event);
};

const onPageChange = (event: any) => {
  lazyParams.value.first = event.first;
  lazyParams.value.rows = event.rows;
  loadLazyRecords(event);
};

const onSearchInput = () => {
  if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
  searchDebounceTimer = setTimeout(() => {
    lazyParams.value.first = 0;
    loadLazyRecords();
  }, 350);
};

const triggerSearchNow = () => {
  if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
  lazyParams.value.first = 0;
  loadLazyRecords();
};

const clearSearch = () => {
  if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
  searchQuery.value = '';
  lazyParams.value.first = 0;
  loadLazyRecords();
};

const setRecordType = (type: string) => {
  selectedRecordType.value = type;
  lazyParams.value.first = 0;
  loadLazyRecords();
};

const viewRecordDetail = async (record: RecordSummary) => {
  detailModalVisible.value = true;
  selectedDetail.value = null;

  if (detailCache.has(record.id)) {
    selectedDetail.value = detailCache.get(record.id);
    return;
  }

  detailLoading.value = true;

  try {
    const response = await axios.get(`/legal-records/record/${record.id}`, {
      params: {
        source_table: record.source_table
      }
    });
    detailCache.set(record.id, response.data);
    selectedDetail.value = response.data;
  } catch (error) {
    console.error('Failed to load record details:', error);
  } finally {
    detailLoading.value = false;
  }
};

const COURT_NAMES_MAP: Record<string, string> = {
  'ZACC': 'Constitutional Court of South Africa',
  'ZASCA': 'Supreme Court of Appeal of South Africa',
  'ZAGPPHC': 'Gauteng High Court, Pretoria',
  'ZAGPJHC': 'Gauteng High Court, Johannesburg',
  'ZAWCHC': 'Western Cape High Court, Cape Town',
  'ZAFSHC': 'Free State High Court, Bloemfontein',
  'ZAKZNDHC': 'KwaZulu-Natal High Court, Durban',
  'ZAKZNHC': 'KwaZulu-Natal High Court, Pietermaritzburg',
  'ZAECGHC': 'Eastern Cape High Court, Grahamstown',
  'ZAECPEHC': 'Eastern Cape High Court, Port Elizabeth',
  'ZAECELHC': 'Eastern Cape High Court, East London',
  'ZAECBHC': 'Eastern Cape High Court, Bhisho',
  'ZALMPPHC': 'Limpopo High Court, Polokwane',
  'ZANWHC': 'North West High Court, Mahikeng',
  'ZANCHC': 'Northern Cape High Court, Kimberley',
  'ZALC': 'Labour Court of South Africa',
  'ZALAC': 'Labour Appeal Court of South Africa',
  'ZACAC': 'Competition Appeal Court of South Africa',
  'ZAEQC': 'Equality Court of South Africa',
  'ZALCC': 'Land Claims Court of South Africa',
  'ZATC': 'Tax Court of South Africa',
  'ZAECC': 'Electoral Court of South Africa',
  'ZALCJHB': 'Labour Court, Johannesburg',
  'ZALCPE': 'Labour Court, Port Elizabeth',
  'ZALCCT': 'Labour Court, Cape Town',
  'ZALCD': 'Labour Court, Durban',
  'ZALMPTHC': 'Limpopo High Court, Thohoyandou',
  'ZAMPMHC': 'Mpumalanga High Court, Middelburg',
  'ZAMPMBHC': 'Mpumalanga High Court, Mbombela',
  'ZAKZDHC': 'KwaZulu-Natal High Court, Durban',
  'ZAKZPHC': 'KwaZulu-Natal High Court, Pietermaritzburg',
  'ZAGPHC': 'Gauteng High Court',
  'ZAKZHC': 'KwaZulu-Natal High Court',
  'ZAECHC': 'Eastern Cape High Court'
};

const formatCourtName = (court: any): string => {
  if (!court) return '';
  const cStr = String(court).trim();
  const cUpper = cStr.toUpperCase();
  if (COURT_NAMES_MAP[cUpper]) {
    return COURT_NAMES_MAP[cUpper];
  }
  return cStr;
};

onMounted(() => {
  loadLazyRecords();
});
</script>

<template>
  <Head title="8OHM | Case Law & Court Judgments" />

  <component :is="LayoutComponent">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-end justify-between mb-8 lg:mb-12 gap-6">
      <div>
        <div class="flex items-center gap-3 mb-2">
          <div class="w-10 h-10 rounded-xl bg-primary/10 border border-primary/20 flex items-center justify-center text-primary shrink-0">
            <Scale class="w-5 h-5" />
          </div>
          <h1 class="text-3xl sm:text-4xl font-black uppercase tracking-tighter text-primary">
            South African Case Law
          </h1>
        </div>
        <div>
          <p class="text-zinc-500 font-bold uppercase tracking-widest text-[10px]">
            South African Case Law from High Courts, Labour Courts, Constitutional Court and more
          </p>
        </div>
      </div>

      <div class="flex items-center gap-3">
        <!-- View Mode Switcher -->
        <div class="flex items-center bg-black/60 border border-white/10 rounded-xl p-1">
          <button @click="viewMode = 'cards'"
            class="px-3 py-2 rounded-lg text-xs font-bold uppercase tracking-wider flex items-center gap-1.5 transition-all cursor-pointer"
            :class="viewMode === 'cards' ? 'btn btn-primary font-bold shadow-md shadow-primary/20' : 'text-zinc-400 hover:text-white'">
            <LayoutGrid class="w-3.5 h-3.5" />
            <span class="hidden sm:inline">Dossier Cards</span>
          </button>
          <button @click="viewMode = 'table'"
            class="px-3 py-2 rounded-lg text-xs font-bold uppercase tracking-wider flex items-center gap-1.5 transition-all cursor-pointer"
            :class="viewMode === 'table' ? 'btn btn-primary font-bold shadow-md shadow-primary/20' : 'text-zinc-400 hover:text-white'">
            <List class="w-3.5 h-3.5" />
            <span class="hidden sm:inline">Table Grid</span>
          </button>
        </div>

        <span
          class="inline-flex items-center gap-2 px-4 py-3 bg-zinc-900 border border-white/10 rounded-xl text-[10px] font-black uppercase tracking-widest text-primary shadow-md">
          <span class="w-2 h-2 rounded-full bg-primary animate-pulse"></span>
          <span v-if="searchQuery.trim()">{{ totalRecords.toLocaleString() }} Matches Found</span>
          <span v-else>{{ totalRecords.toLocaleString() }} Active Records</span>
        </span>
      </div>
    </div>

    <!-- Standard Tier Upgrade Notice Banner (if not Pro) -->
    <div v-if="!isPro" class="bg-gradient-to-r from-primary/10 via-amber-500/10 to-transparent border border-primary/30 p-6 rounded-[2rem] flex flex-col sm:flex-row items-start sm:items-center justify-between gap-6 shadow-xl mb-8">
      <div class="space-y-1.5 max-w-2xl">
        <div class="flex items-center gap-2 text-primary font-black uppercase text-xs tracking-wider">
          <Sparkles class="w-4 h-4" /> Standard Registered Preview Mode
        </div>
        <p class="text-xs text-zinc-300 leading-relaxed">
          You are viewing basic case titles and summaries. Binding <strong class="text-white">Ratio Decidendi</strong>, judicial bench details, full precedent citation networks, and unredacted formal court orders require an active Pro subscription.
        </p>
      </div>
      <a href="/#pricing" class="btn btn-primary px-5 py-3 text-xs font-black uppercase tracking-wider rounded-xl shadow-lg shadow-primary/20 flex items-center gap-2 shrink-0">
        <span>Unlock Now</span>
        <ArrowRight class="w-4 h-4" />
      </a>
    </div>

    <!-- Filter & Search Controls Container -->
    <div
      class="bg-zinc-900/40 rounded-[2rem] lg:rounded-[3rem] border border-white/5 overflow-hidden p-6 sm:p-8 space-y-6 mb-8">
      <div class="flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-4">

        <!-- Global Search Field -->
        <div class="relative flex-1 max-w-2xl">
          <Search class="absolute left-4 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-500" />
          <input type="text" v-model="searchQuery" @input="onSearchInput" @keydown.enter="triggerSearchNow"
            placeholder="Search by Case #, Applicant, Respondent, Court, or Keywords (Enter to search)..."
            class="w-full bg-black/60 border border-white/10 rounded-xl py-3.5 pl-11 pr-11 text-xs font-bold text-white focus:ring-1 focus:ring-primary/50 focus:border-primary/50 placeholder:text-zinc-500 shadow-inner" />
          <div class="absolute right-3.5 top-1/2 -translate-y-1/2 flex items-center">
            <Loader2 v-if="loading" class="w-4 h-4 text-primary animate-spin" />
            <button
              v-else-if="searchQuery"
              @click="clearSearch"
              type="button"
              class="p-1 text-zinc-500 hover:text-white rounded-md hover:bg-white/10 transition cursor-pointer"
              title="Clear search">
              <X class="w-3.5 h-3.5" />
            </button>
          </div>
        </div>

        <!-- Court / Source Dropdown Selection -->
        <div class="flex flex-wrap items-center gap-3">
          <div class="relative min-w-[260px]">
            <select :value="selectedRecordType" @change="setRecordType(($event.target as HTMLSelectElement).value)"
              class="w-full bg-black/60 border border-white/10 rounded-xl py-3 px-4 text-xs font-bold text-white focus:ring-1 focus:ring-primary/50 focus:border-primary/50">
              <option value="">All Courts</option>
              <option v-for="filter in filters" :key="filter.target_name" :value="filter.target_name">
                {{ filter.vanity_name }}
              </option>
            </select>
          </div>

          <button @click="loadLazyRecords()"
            class="p-3 bg-zinc-800 border border-white/10 text-zinc-300 hover:text-white hover:bg-zinc-700 rounded-xl transition-all flex items-center justify-center cursor-pointer"
            title="Refresh Dataset">
            <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': loading }" />
          </button>
        </div>
      </div>
    </div>

    <!-- VIEW MODE 1: JUDICIAL DECISION EXPLORER & DOSSIER INDEX (CARDS VIEW) -->
    <div v-if="viewMode === 'cards'" class="space-y-6">
      <div class="flex items-center justify-between">
        <div>
          <h3 class="text-lg font-black uppercase tracking-tight text-white flex items-center gap-2">
            <Sparkles class="w-4 h-4 text-primary" />
            Judicial Decision Explorer &amp; Dossier Index
          </h3>
          <p class="text-xs text-zinc-400">
            Searchable repository of detailed court judgments with ratio decidendi, judges, citations, and complete dossiers.
          </p>
        </div>
      </div>

      <!-- Loading State Skeleton (Initial or Empty Load) -->
      <div v-if="loading && records.length === 0" class="space-y-4">
        <div v-for="i in 4" :key="i" class="bg-zinc-900/40 border border-white/5 p-6 rounded-2xl space-y-4">
          <div class="flex items-center justify-between">
            <Skeleton width="30%" height="1.5rem" class="bg-zinc-800" />
            <Skeleton width="15%" height="1.5rem" class="bg-zinc-800" />
          </div>
          <Skeleton width="70%" height="1.8rem" class="bg-zinc-800" />
          <Skeleton width="100%" height="4rem" class="bg-zinc-800 rounded-xl" />
        </div>
      </div>

      <!-- Empty State -->
      <div v-else-if="records.length === 0" class="bg-zinc-900/40 rounded-[2rem] border border-white/5 py-20 text-center flex flex-col items-center">
        <div class="w-16 h-16 bg-zinc-800/50 rounded-full flex items-center justify-center mb-4 border border-white/5">
          <Database class="w-8 h-8 text-zinc-600" />
        </div>
        <h3 class="text-xl font-black uppercase tracking-tighter text-zinc-400 mb-1">
          <span v-if="searchQuery.trim()">No case records found for &ldquo;{{ searchQuery }}&rdquo;</span>
          <span v-else>No case records found</span>
        </h3>
        <p class="text-zinc-500 font-bold uppercase tracking-widest text-[10px] mb-4">Try adjusting your search terms or court filter</p>
        <button
          v-if="searchQuery || selectedRecordType"
          @click="clearSearch(); selectedRecordType = ''; loadLazyRecords();"
          class="btn btn-primary px-4 py-2 text-xs font-bold uppercase tracking-wider rounded-xl cursor-pointer">
          Reset All Filters
        </button>
      </div>

      <!-- Dossier Cards Grid -->
      <div v-else class="space-y-4 transition-opacity duration-200" :class="{ 'opacity-60 pointer-events-none': loading }">
        <div v-for="c in records" :key="c.id"
          class="bg-zinc-900/40 border border-white/5 hover:border-primary/40 transition-all p-6 rounded-2xl space-y-4 group">
          <!-- Card Header Badges & View Dossier Button -->
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
              <span v-if="c.case_number"
                class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-primary/10 text-primary border border-primary/20"
                v-html="highlightMatch(c.case_number, searchQuery)">
              </span>
              <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-white/5 text-zinc-300 border border-white/10">
                {{ formatCourtName(c.court) }}
              </span>
              <span v-if="c.reportable"
                class="px-2 py-0.5 rounded-full text-[9px] font-bold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                Reportable Precedent
              </span>
              <span v-if="c.duration_days !== null && c.duration_days !== undefined"
                class="px-2 py-0.5 rounded-full text-[9px] font-bold bg-purple-500/10 text-purple-400 border border-purple-500/20 flex items-center gap-1">
                <Clock class="w-3 h-3" /> {{ c.duration_days }}d to Judgment
              </span>
              <span v-if="!isPro"
                class="px-2 py-0.5 rounded-full text-[9px] font-bold bg-amber-500/10 text-amber-400 border border-amber-500/20 flex items-center gap-1">
                <Lock class="w-3 h-3" /> Preview
              </span>
            </div>

            <div class="flex items-center gap-3 text-xs text-zinc-400">
              <span v-if="c.document_date || c.judgment_date" class="font-bold font-mono text-[11px] text-zinc-400">
                {{ c.document_date || c.judgment_date }}
              </span>
              <button @click="viewRecordDetail(c)"
                class="btn btn-primary px-3.5 py-1.5 text-[10px] font-black uppercase tracking-wider rounded-xl flex items-center gap-1.5 shadow-md shadow-primary/20 cursor-pointer">
                <span>View Dossier</span>
                <Scale class="w-3.5 h-3.5" />
              </button>
            </div>
          </div>

          <!-- Case Title (Always Visible) -->
          <h4 class="text-base font-bold text-white hover:text-primary transition cursor-pointer" @click="viewRecordDetail(c)"
            v-html="highlightMatch(c.title, searchQuery)">
          </h4>

          <!-- Summary / Ratio Decidendi Excerpt -->
          <div v-if="c.summary || c.ratio_decidendi" class="bg-zinc-900/60 p-4 rounded-xl border border-white/5 text-xs text-zinc-300">
            <span class="text-[10px] font-bold uppercase tracking-wider text-amber-400 flex items-center gap-1 mb-1.5">
              <Bookmark class="w-3.5 h-3.5" />
              {{ c.ratio_decidendi && isPro ? 'Ratio Decidendi / Core Principle' : 'Executive Summary / Matter' }}
            </span>
            <p class="line-clamp-2 leading-relaxed font-sans text-zinc-300"
              v-html="highlightMatch(c.summary || c.ratio_decidendi, searchQuery)">
            </p>
          </div>

          <!-- Card Footer (Bench & Precedent Count) -->
          <div class="flex flex-wrap items-center justify-between text-xs text-zinc-400 pt-2 border-t border-white/5 gap-2">
            <div class="flex items-center gap-2">
              <Users class="w-3.5 h-3.5 text-zinc-500" />
              <span class="text-zinc-300 font-medium"
                v-html="highlightMatch(c.judges && c.judges.length ? c.judges.join(', ') : (c.applicant && c.respondent ? c.applicant + ' v ' + c.respondent : 'Bench / Commissioner Panel'), searchQuery)">
              </span>
            </div>

            <div class="flex items-center gap-4 text-[11px]">
              <span v-if="c.precedents_count !== undefined && c.precedents_count > 0" class="flex items-center gap-1 text-primary font-bold">
                <BookOpen class="w-3.5 h-3.5" />
                {{ c.precedents_count }} Citations
              </span>
              <a v-if="c.source_url" :href="c.source_url" target="_blank" rel="noopener noreferrer"
                class="hover:text-white flex items-center gap-1 transition text-zinc-400">
                <span>SAFLII Link</span>
                <ExternalLink class="w-3 h-3" />
              </a>
            </div>
          </div>
        </div>

        <!-- Paginator for Cards View -->
        <div class="bg-zinc-900/40 rounded-2xl border border-white/5 p-4 flex justify-center">
          <Paginator :first="lazyParams.first" :rows="lazyParams.rows" :totalRecords="totalRecords"
            :rowsPerPageOptions="[10, 25, 50, 100]" @page="onPageChange" class="p-datatable-dark-custom" />
        </div>
      </div>
    </div>

    <!-- VIEW MODE 2: PRIME VUE DATATABLE -->
    <div v-else class="bg-zinc-900/40 rounded-[2rem] lg:rounded-[3rem] border border-white/5 overflow-hidden p-6 sm:p-8 space-y-4">
      <!-- Admin Batch Selection Action Bar -->
      <div v-if="isAdmin && selectedRecords.length > 0"
        class="bg-amber-500/10 border border-amber-500/30 p-4 rounded-2xl flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 animate-in fade-in slide-in-from-top-2 duration-200">
        <div class="flex items-center gap-3">
          <div class="w-8 h-8 rounded-lg bg-amber-500/20 text-amber-400 flex items-center justify-center font-bold text-xs">
            {{ selectedRecords.length }}
          </div>
          <div>
            <p class="text-xs font-black uppercase tracking-wider text-white">
              {{ selectedRecords.length }} Record(s) Selected
            </p>
            <p class="text-[10px] text-zinc-400">Perform bulk administrative review operations</p>
          </div>
        </div>

        <div class="flex items-center gap-2">
          <button @click="batchMarkForReview(true)" :disabled="batchReviewLoading"
            class="px-4 py-2 bg-amber-500 hover:bg-amber-400 text-black font-black text-xs uppercase tracking-wider rounded-xl flex items-center gap-1.5 transition-all shadow-md shadow-amber-500/20 cursor-pointer disabled:opacity-50">
            <AlertCircle class="w-3.5 h-3.5" />
            <span>{{ batchReviewLoading ? 'Marking...' : 'Mark for Human Review' }}</span>
          </button>
          <button @click="selectedRecords = []"
            class="px-3 py-2 bg-white/5 hover:bg-white/10 text-zinc-300 hover:text-white text-xs font-bold uppercase tracking-wider rounded-xl transition-all cursor-pointer">
            Clear
          </button>
        </div>
      </div>

      <!-- Batch Success Notification -->
      <div v-if="batchSuccessMessage"
        class="bg-emerald-500/10 border border-emerald-500/30 p-3.5 rounded-2xl flex items-center gap-2.5 text-xs text-emerald-400 font-bold animate-in fade-in duration-200">
        <CheckSquare class="w-4 h-4 text-emerald-400 shrink-0" />
        <span>{{ batchSuccessMessage }}</span>
      </div>

      <DataTable :value="records" v-model:selection="selectedRecords" :lazy="true" :totalRecords="totalRecords" :loading="loading" :sortField="lazyParams.sortField"
        :sortOrder="lazyParams.sortOrder" @page="onLazy" @sort="onLazy" @filter="onLazy" paginator :rows="lazyParams.rows"
        :first="lazyParams.first" :rowsPerPageOptions="[10, 25, 50, 100]" dataKey="id"
        tableStyle="min-width: 60rem" class="p-datatable-dark-custom">
        <template #empty>
          <div class="py-20 text-center flex flex-col items-center">
            <div
              class="w-16 h-16 bg-zinc-800/50 rounded-full flex items-center justify-center mb-4 border border-white/5">
              <Database class="w-8 h-8 text-zinc-600" />
            </div>
            <h3 class="text-xl font-black uppercase tracking-tighter text-zinc-400 mb-1">
              <span v-if="searchQuery.trim()">No case records found for &ldquo;{{ searchQuery }}&rdquo;</span>
              <span v-else>No case records found</span>
            </h3>
            <p class="text-zinc-500 font-bold uppercase tracking-widest text-[10px] mb-4">Try adjusting your search terms or filters</p>
            <button
              v-if="searchQuery || selectedRecordType"
              @click="clearSearch(); selectedRecordType = ''; loadLazyRecords();"
              class="btn btn-primary px-4 py-2 text-xs font-bold uppercase tracking-wider rounded-xl cursor-pointer">
              Reset All Filters
            </button>
          </div>
        </template>

        <!-- Selection Checkbox Column (Admin & Standard) -->
        <Column v-if="isAdmin" selectionMode="multiple" headerStyle="width: 3rem" />

        <Column field="case_number" header="Case Reference" sortable style="width: 16%">
          <template #body="{ data }">
            <div class="flex items-center gap-2">
              <a v-if="data.source_url && data.case_number" :href="data.source_url" target="_blank" rel="noopener noreferrer"
                class="font-mono text-xs font-bold px-3 py-1.5 bg-black/60 border border-primary/20 hover:border-primary/50 text-primary hover:text-white rounded-lg inline-flex items-center gap-1.5 shadow-sm transition group"
                title="Open source judgment on SAFLII">
                <span v-html="highlightMatch(data.case_number, searchQuery)"></span>
                <ExternalLink class="w-2.5 h-2.5 opacity-50 group-hover:opacity-100" />
              </a>
              <span v-else-if="data.case_number"
                class="font-mono text-xs font-bold px-3 py-1.5 bg-black/60 border border-primary/20 text-primary rounded-lg inline-block shadow-sm"
                v-html="highlightMatch(data.case_number, searchQuery)">
              </span>
              <span v-else class="text-xs text-zinc-500 font-bold uppercase tracking-widest">N/A</span>
            </div>
          </template>
          <template #loading>
            <Skeleton width="80%" height="1.5rem" class="bg-zinc-800" />
          </template>
        </Column>

        <Column field="court" header="Court / Forum" sortable style="width: 18%">
          <template #body="{ data }">
            <span
              class="px-3 py-1 bg-white/5 border border-white/10 text-zinc-200 font-bold text-[10px] uppercase tracking-wider rounded-lg inline-block shadow-sm">
              {{ formatCourtName(data.court) }}
            </span>
          </template>
          <template #loading>
            <Skeleton width="60%" height="1.5rem" class="bg-zinc-800" />
          </template>
        </Column>

        <Column field="document_date" header="Judgment Date" sortable style="width: 14%">
          <template #body="{ data }">
            <span class="text-xs font-bold font-mono text-zinc-300 tracking-wider">
              {{ data.judgment_date || data.document_date || 'N/A' }}
            </span>
          </template>
          <template #loading>
            <Skeleton width="70%" height="1.5rem" class="bg-zinc-800" />
          </template>
        </Column>

        <Column field="title" header="Title / Matter" style="width: 34%">
          <template #body="{ data }">
            <div
              class="font-bold text-sm text-white uppercase tracking-tight hover:text-primary transition cursor-pointer"
              @click="viewRecordDetail(data)"
              v-html="highlightMatch(data.title, searchQuery)">
            </div>
            <div v-if="data.ratio_decidendi || data.summary" class="text-[10px] text-zinc-400 font-medium line-clamp-1 mt-1"
              v-html="highlightMatch(data.ratio_decidendi || data.summary, searchQuery)">
            </div>
          </template>
          <template #loading>
            <Skeleton width="90%" height="1.5rem" class="bg-zinc-800" />
          </template>
        </Column>

        <Column header="Actions" style="width: 18%" class="text-right">
          <template #body="{ data }">
            <div class="flex items-center justify-end gap-2">
              <a v-if="data.source_url" :href="data.source_url" target="_blank" rel="noopener noreferrer"
                class="px-2.5 py-1.5 bg-white/5 hover:bg-white/10 text-zinc-300 hover:text-white border border-white/10 rounded-xl transition-all flex items-center gap-1.5 text-[10px] font-bold shrink-0 cursor-pointer"
                title="Open original judgment on SAFLII">
                <span>SAFLII</span>
                <ExternalLink class="w-3 h-3 text-primary" />
              </a>
              <button @click="viewRecordDetail(data)"
                class="btn btn-primary px-3 py-1.5 text-[10px] font-black uppercase tracking-wider rounded-xl flex items-center justify-center gap-1.5 shadow-md shadow-primary/20 cursor-pointer shrink-0">
                <Scale class="w-3.5 h-3.5" />
                <span>Dossier</span>
              </button>
            </div>
          </template>
        </Column>
      </DataTable>
    </div>

    <!-- AI Disclaimer Notice -->
    <div class="mt-8 bg-zinc-900/40 border border-white/5 rounded-2xl sm:rounded-3xl p-5 sm:p-6 flex items-start gap-4 text-xs text-zinc-400">
      <div class="w-8 h-8 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-400 shrink-0 mt-0.5">
        <AlertTriangle class="w-4 h-4" />
      </div>
      <div class="space-y-1 leading-relaxed">
        <h4 class="font-black uppercase tracking-wider text-zinc-300 text-[11px] flex items-center gap-1.5">
          <span>AI-Assisted Legal Intelligence &amp; Analysis Disclaimer</span>
        </h4>
        <p class="text-zinc-400 text-xs">
          Executive summaries, extracted binding principles (ratio decidendi), subject classifications, and case metadata are processed with the assistance of artificial intelligence and machine learning models. AI can make mistakes, misinterpret context, or produce factual errors. Always review and cross-reference citations and full judgments with the official court transcripts or law reports before relying on them for legal proceedings or formal advice.
        </p>
      </div>
    </div>

    <!-- Document Detail Modal -->
    <RecordDetailModal
      :show="detailModalVisible"
      :loading="detailLoading"
      :record-detail="selectedDetail"
      category="cases"
      @close="detailModalVisible = false"
      @review-updated="handleReviewUpdated"
    />
  </component>
</template>

<style>
.p-datatable-dark-custom {
  background: transparent !important;
}

.p-datatable-dark-custom .p-datatable-header,
.p-datatable-dark-custom .p-datatable-footer {
  background: transparent !important;
  border: none !important;
}

.p-datatable-dark-custom .p-datatable-thead>tr>th {
  background: transparent !important;
  color: #a1a1aa !important;
  font-weight: 900 !important;
  text-transform: uppercase !important;
  font-size: 10px !important;
  letter-spacing: 0.2em !important;
  border-bottom: 1px solid rgba(255, 255, 255, 0.08) !important;
  padding: 1rem 1.5rem !important;
}

.p-datatable-dark-custom .p-datatable-tbody>tr {
  background: rgba(0, 0, 0, 0.3) !important;
  border-bottom: 1px solid rgba(255, 255, 255, 0.05) !important;
  transition: all 0.2s ease !important;
}

.p-datatable-dark-custom .p-datatable-tbody>tr:hover {
  background: rgba(39, 39, 42, 0.6) !important;
}

.p-datatable-dark-custom .p-datatable-tbody>tr>td {
  padding: 1.25rem 1.5rem !important;
  border: none !important;
}

.p-datatable-dark-custom .p-paginator {
  background: transparent !important;
  border: none !important;
  padding-top: 1.5rem !important;
  color: #e4e4e7 !important;
}

.p-datatable-dark-custom .p-paginator .p-paginator-first,
.p-datatable-dark-custom .p-paginator .p-paginator-prev,
.p-datatable-dark-custom .p-paginator .p-paginator-next,
.p-datatable-dark-custom .p-paginator .p-paginator-last,
.p-datatable-dark-custom .p-paginator .p-paginator-page {
  background: rgba(39, 39, 42, 0.8) !important;
  color: #ffffff !important;
  border: 1px solid rgba(255, 255, 255, 0.1) !important;
  border-radius: 0.75rem !important;
  margin: 0 0.125rem !important;
  min-width: 2.5rem !important;
  height: 2.5rem !important;
  display: inline-flex !important;
  align-items: center !important;
  justify-content: center !important;
}

.p-datatable-dark-custom .p-paginator .p-paginator-page.p-highlight {
  background: var(--color-primary, #ff8800) !important;
  color: #000000 !important;
  font-weight: 900 !important;
  border-color: var(--color-primary, #ff8800) !important;
}

.p-datatable-dark-custom .p-paginator svg,
.p-datatable-dark-custom .p-paginator .p-icon {
  fill: #ffffff !important;
  color: #ffffff !important;
  width: 1rem !important;
  height: 1rem !important;
}
</style>
