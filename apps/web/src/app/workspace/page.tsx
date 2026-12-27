'use client';

import { useEffect, useState } from 'react';
import Link from 'next/link';
import {
  Archive,
  ArrowUpDown,
  BookOpen,
  CalendarDays,
  Check,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  ChevronUp,
  FolderOpen,
  Info,
  LayoutGrid,
  RefreshCw,
  RotateCcw,
  Search,
  SlidersHorizontal,
  Tag,
  TrendingUp,
  X,
} from 'lucide-react';
import { motion } from 'framer-motion';
import ProtectedRoute from '@/components/ProtectedRoute';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { ViewToggle, type ViewMode } from '@/components/ui/view-toggle';
import { MentorWorkspaceView } from '@/components/workspace/MentorWorkspaceView';
import { ScheduleCalendarView } from '@/components/workspace/ScheduleCalendarView';
import { ScheduleWorkspaceShell } from '@/components/workspace/ScheduleWorkspaceShell';
import { apiClient } from '@/lib/api';
import { alertActions } from '@/store/useAlertStore';
import { getErrorMessage } from '@/lib/get-error-message';
import { useAuthStore } from '@/store/useAuthStore';
import { useWorkspaceStore } from '@/store/useWorkspaceStore';
import { CertificateModal } from '@/components/workspace/CertificateModal';
import type { AccessStatus, WorkspaceAccess } from '@/types/workspace';

const filters: Array<{ label: string; value?: AccessStatus }> = [
  { label: 'Aktif', value: 'ACTIVE' },
  { label: 'Menunggu', value: 'WAITING' },
  { label: 'Selesai', value: 'COMPLETED' },
  { label: 'Semua' },
];

function date(value?: string | null): string {
  return value ? new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)) : 'Belum dijadwalkan';
}

function getStatusBadgeClass(status: AccessStatus, isArchived: boolean): string {
  if (isArchived) {
    return 'border-zinc-400/40 bg-zinc-500/10 text-zinc-700 dark:text-zinc-300';
  }
  switch (status) {
    case 'ACTIVE':
      return 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300';
    case 'WAITING':
      return 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300';
    case 'COMPLETED':
      return 'border-sky-500/30 bg-sky-500/10 text-sky-700 dark:text-sky-300';
    default:
      return 'border-border bg-muted/60 text-muted-foreground';
  }
}

function getStatusText(status: AccessStatus, isArchived: boolean): string {
  if (isArchived) return 'Arsip';
  switch (status) {
    case 'ACTIVE':
      return 'Aktif';
    case 'WAITING':
      return 'Menunggu';
    case 'COMPLETED':
      return 'Selesai';
    default:
      return status;
  }
}

function matchesMode(access: WorkspaceAccess, selectedMode: string): boolean {
  const target = selectedMode.toLowerCase();
  const batchMode = String(access.batch?.mode || '').toLowerCase();
  const sessionMode = String(access.next_session?.mode || '').toLowerCase();
  const tagText = (access.program.tags || [])
    .map((t) => `${t.code} ${t.name}`.toLowerCase())
    .join(' ');

  if (target === 'daring') {
    return (
      batchMode === 'online' ||
      batchMode === 'hybrid' ||
      sessionMode === 'online' ||
      sessionMode === 'hybrid' ||
      tagText.includes('daring') ||
      tagText.includes('online')
    );
  }
  if (target === 'luring') {
    return (
      batchMode === 'offline' ||
      batchMode === 'hybrid' ||
      sessionMode === 'offline' ||
      sessionMode === 'hybrid' ||
      tagText.includes('luring') ||
      tagText.includes('offline')
    );
  }
  return true;
}

function getCoverTone(categoryType?: string | null): string {
  switch (categoryType) {
    case 'Chapter':
      return 'from-amber-50 to-stone-100 dark:from-amber-950/35 dark:to-zinc-900';
    case 'Partnership':
      return 'from-sky-50 to-slate-100 dark:from-sky-950/35 dark:to-zinc-900';
    default:
      return 'from-stone-100 to-zinc-200/80 dark:from-zinc-800/80 dark:to-zinc-900';
  }
}

function AccessCard({
  access,
  onArchive,
  onRestore,
}: {
  access: WorkspaceAccess;
  onArchive: (id: number) => void;
  onRestore: (id: number) => void;
}) {
  const isArchived = Boolean(access.archived_at);
  const coverSrc = access.program.cover_url || access.program.thumbnail_url;
  const visibleTags = access.program.tags?.slice(0, 3) ?? [];
  const extraTagCount = Math.max(0, (access.program.tags?.length ?? 0) - visibleTags.length);
  const showCornerBadge = isArchived || access.status !== 'ACTIVE';

  return (
    <motion.article
      layout
      initial={{ opacity: 0, y: 10 }}
      animate={{ opacity: 1, y: 0 }}
      className="h-full"
    >
      <Card className="group flex h-full flex-col overflow-hidden rounded-2xl border-border bg-card shadow-none transition-colors hover:border-foreground/25">
        {/* Program Cover with top-left icon actions (TrendingUp Detail + Archive/Restore) */}
        <div
          className={`relative aspect-[16/10] w-full shrink-0 overflow-hidden bg-gradient-to-br ${getCoverTone(access.program.category_type)}`}
        >
          <Link
            href={`/workspace/accesses/${access.id}`}
            className="block size-full"
            aria-label={`Detail program ${access.program.name}`}
          >
            {coverSrc ? (
              <img
                src={coverSrc}
                alt={access.program.name}
                className="size-full object-cover transition-transform duration-300 group-hover:scale-105"
              />
            ) : (
              <div className="grid size-full place-items-center text-muted-foreground/45 transition-transform duration-300 group-hover:scale-105">
                <BookOpen className="size-10" strokeWidth={1.5} />
              </div>
            )}
          </Link>

          {/* Top-left floating icon actions: Detail Program (TrendingUp) & Archive/Restore */}
          <div className="absolute left-2.5 top-2.5 z-10 flex items-center gap-1.5">
            <Button
              asChild
              variant="secondary"
              size="icon"
              className="size-8 rounded-lg border border-border/70 bg-background/90 text-foreground shadow-sm backdrop-blur-md transition-colors hover:bg-primary hover:text-primary-foreground"
            >
              <Link
                href={`/workspace/accesses/${access.id}`}
                title="Detail Program"
                aria-label={`Detail Program ${access.program.name}`}
              >
                <TrendingUp className="size-4" />
              </Link>
            </Button>

            {isArchived ? (
              <Button
                type="button"
                variant="secondary"
                size="icon"
                className="size-8 rounded-lg border border-border/70 bg-background/90 text-foreground shadow-sm backdrop-blur-md transition-colors hover:bg-primary hover:text-primary-foreground"
                title="Pulihkan ke daftar utama"
                aria-label={`Pulihkan ${access.program.name}`}
                onClick={(e) => {
                  e.stopPropagation();
                  onRestore(access.id);
                }}
              >
                <RotateCcw className="size-3.5" />
              </Button>
            ) : (
              <Button
                type="button"
                variant="secondary"
                size="icon"
                className="size-8 rounded-lg border border-border/70 bg-background/90 text-muted-foreground shadow-sm backdrop-blur-md transition-colors hover:bg-background hover:text-foreground"
                title="Arsipkan program"
                aria-label={`Arsipkan ${access.program.name}`}
                onClick={(e) => {
                  e.stopPropagation();
                  onArchive(access.id);
                }}
              >
                <Archive className="size-3.5" />
              </Button>
            )}
          </div>

          {showCornerBadge && (
            <Badge
              variant="outline"
              className={`absolute right-2.5 top-2.5 border backdrop-blur-sm text-[10px] font-medium ${getStatusBadgeClass(access.status, isArchived)}`}
            >
              {getStatusText(access.status, isArchived)}
            </Badge>
          )}
        </div>

        {/* Ultra-clean Bottom Section: Title, Category & Related Tags only */}
        <CardContent className="flex flex-1 flex-col gap-2 p-4">
          <Link
            href={`/workspace/accesses/${access.id}`}
            className="line-clamp-2 text-base font-semibold leading-snug tracking-tight text-foreground transition-colors hover:text-primary"
          >
            {access.program.name}
          </Link>

          {(access.program.category_type || visibleTags.length > 0) && (
            <div className="mt-auto flex flex-wrap items-center gap-1.5 pt-1">
              {access.program.category_type && (
                <Badge variant="outline" className="px-2 py-0.5 text-[10px] font-medium">
                  {access.program.category_type}
                </Badge>
              )}
              {visibleTags.map((tag) => (
                <Badge
                  key={tag.code}
                  variant="secondary"
                  className="px-2 py-0.5 text-[10px] font-normal"
                >
                  {tag.name}
                </Badge>
              ))}
              {extraTagCount > 0 && (
                <span className="text-[10px] font-medium text-muted-foreground">
                  +{extraTagCount}
                </span>
              )}
            </div>
          )}
        </CardContent>
      </Card>
    </motion.article>
  );
}

export default function WorkspacePage() {
  const { isAuthenticated, user } = useAuthStore();
  const [activeTab, setActiveTab] = useState<WorkspaceTab>('programs');

  // All enrollments (active + archived) & indexed tags from API
  const [activeAccesses, setActiveAccesses] = useState<WorkspaceAccess[]>([]);
  const [archivedAccesses, setArchivedAccesses] = useState<WorkspaceAccess[]>([]);
  const [apiTags, setApiTags] = useState<ProgramTag[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  // Filters, sorting, pagination & view state (matching /programs, /orders, /wallet)
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState<AccessStatus | undefined>('ACTIVE');
  const [archived, setArchived] = useState(false);
  const [currentPage, setCurrentPage] = useState(1);
  const [code, setCode] = useState('');
  const [codeType, setCodeType] = useState<'enrollment-code' | 'voucher'>('enrollment-code');
  const [redeeming, setRedeeming] = useState(false);

  useEffect(() => {
    if (activeTab === 'student') {
      const timeout = window.setTimeout(() => {
        void fetchWorkspace({ search: search || undefined, status, archived: archived ? 1 : 0, page: currentPage, per_page: 12, sort_by: 'last_accessed_at', sort_dir: 'desc' });
      }, 250);
      return () => window.clearTimeout(timeout);
    }
  }, [activeTab, archived, currentPage, fetchWorkspace, search, status]);

  const handleArchive = async (id: number) => {
    try {
      await archive(id);
      alertActions.success('Kartu diarsipkan', 'Entitlement tetap aktif dan dapat dipulihkan kapan saja.');
    } catch {
      alertActions.error('Gagal mengarsipkan', 'Kartu Workspace tidak dapat diarsipkan.');
    }
  };
  const handleRestore = async (id: number) => {
    try { await restore(id); alertActions.success('Kartu dipulihkan', 'Enrollment kembali tampil di Workspace utama.'); }
    catch { alertActions.error('Gagal memulihkan', 'Kartu Workspace tidak dapat dipulihkan.'); }
  };

  const isMentorRole = Boolean(
    user?.roles?.some((r) => ['mentor', 'mentor_utama', 'mentor_harian'].includes(r))
  );

  const headerEyebrow =
    activeTab === 'programs'
      ? 'My Programs'
      : activeTab === 'schedule'
        ? isMentorRole
          ? 'Schedule · Mentor'
          : 'Schedule · Student'
        : 'Materials';

  const headerDescription =
    activeTab === 'programs'
      ? 'Semua program belajar, jadwal tatap muka, dan asesmen CBT Anda dalam satu antarmuka terstruktur.'
      : activeTab === 'schedule'
        ? isMentorRole
          ? 'Kalender jadwal mengajar, presensi kelas real-time, catatan mandiri, serta rekap honor mengajar digital.'
          : 'Kalender jadwal belajar lintas program yang Anda ikuti lengkap dengan filter warna per program dan catatan to-do pribadi. Pengaturan jadwal bersama mentor dilakukan di dalam My Programs → Detail Program.'
        : 'Kumpulan seluruh modul dan materi belajar terbit dari program yang Anda ikuti.';

  const activeTagTone = activeTagObj
    ? getGroupTone(activeTagObj.group?.trim() || 'Tag Lainnya')
    : null;

  return (
    <ProtectedRoute>
      <main className="mx-auto min-h-[70vh] w-full max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
        <header className="grid gap-6 border-b border-zinc-200 pb-8 dark:border-zinc-800 lg:grid-cols-[1fr_auto] lg:items-end">
          <div>
            <div className="flex items-center gap-2 mb-2">
              <span className="text-xs font-semibold uppercase tracking-[0.18em] text-primary">
                {activeTab === 'student' ? 'Arkanin Plus (A+) Learning' : 'Arkanin Teams (A-Teams)'}
              </span>
            </div>
            <h1 className="text-4xl font-semibold tracking-tight sm:text-5xl">Workspace</h1>
            <p className="mt-3 max-w-2xl text-zinc-500">
              {activeTab === 'student'
                ? 'Semua program belajar, jadwal tatap muka, dan asesmen CBT Anda dalam satu antarmuka terstruktur.'
                : 'Portal mengajar pengajar Arkanin: presensi kelas real-time, jadwal mengajar, dan rekap honor digital.'}
            </p>
          </div>

          <div className="flex flex-col sm:flex-row items-end gap-3">
            {/* Mode Switch: Student A+ vs Mentor A-Teams */}
            <div className="flex rounded-xl border border-zinc-200 bg-zinc-100 p-1 dark:border-zinc-700 dark:bg-zinc-900">
              <button
                type="button"
                onClick={() => setActiveTab('student')}
                className={`flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors ${
                  activeTab === 'student' ? 'bg-white text-foreground shadow-sm dark:bg-zinc-800' : 'text-zinc-500 hover:text-foreground'
                }`}
              >
                <BookOpen className="size-3.5" />
                Siswa (A+)
              </button>
              <button
                type="button"
                onClick={() => setActiveTab('mentor')}
                className={`flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors ${
                  activeTab === 'mentor' ? 'bg-white text-foreground shadow-sm dark:bg-zinc-800' : 'text-zinc-500 hover:text-foreground'
                }`}
              >
                <GraduationCap className="size-3.5" />
                Mengajar (A-Teams)
              </button>
            </div>

            {activeTab === 'student' && (
              <div className="grid grid-cols-3 gap-2 text-center">
                <div className="rounded-xl bg-zinc-100 px-3.5 py-2 dark:bg-zinc-900"><strong className="block text-lg">{summary.ACTIVE ?? 0}</strong><span className="text-xs text-zinc-500">Aktif</span></div>
                <div className="rounded-xl bg-zinc-100 px-3.5 py-2 dark:bg-zinc-900"><strong className="block text-lg">{summary.WAITING ?? 0}</strong><span className="text-xs text-zinc-500">Menunggu</span></div>
                <div className="rounded-xl bg-zinc-100 px-3.5 py-2 dark:bg-zinc-900"><strong className="block text-lg">{summary.COMPLETED ?? 0}</strong><span className="text-xs text-zinc-500">Selesai</span></div>
              </div>
            )}
          </div>
        </header>

        {activeTab === 'mentor' ? (
          <div className="mt-8">
            {isMentorRole ? (
              <MentorWorkspaceView />
            ) : (
              <ScheduleWorkspaceShell
                role="student"
                calendarNode={<ScheduleCalendarView mode="student" />}
              />
            )}
          </div>
        ) : (
          <>
            <section className="my-6 grid gap-4 rounded-2xl border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-800 dark:bg-zinc-900/40 lg:grid-cols-[auto_1fr_auto] lg:items-center">
              <div className="flex items-center gap-3"><div className="grid size-10 place-items-center rounded-xl bg-primary/10 text-primary"><KeyRound className="size-5" /></div><div><h2 className="text-sm font-semibold">Punya kode akses?</h2><p className="text-xs text-zinc-500">Voucher atau enrollment code</p></div></div>
              <div className="grid gap-2 sm:grid-cols-[auto_1fr]"><div className="flex rounded-xl border border-zinc-200 bg-white p-1 dark:border-zinc-700 dark:bg-zinc-950"><button type="button" className={`min-h-9 rounded-lg px-3 text-xs font-medium ${codeType === 'enrollment-code' ? 'bg-primary text-primary-foreground' : 'text-zinc-500'}`} onClick={() => setCodeType('enrollment-code')}>Enrollment</button><button type="button" className={`min-h-9 rounded-lg px-3 text-xs font-medium ${codeType === 'voucher' ? 'bg-primary text-primary-foreground' : 'text-zinc-500'}`} onClick={() => setCodeType('voucher')}>Voucher</button></div><Input value={code} onChange={(event) => setCode(event.target.value.toUpperCase())} placeholder="Masukkan kode" className="min-h-11 bg-white font-mono uppercase dark:bg-zinc-950" /></div>
              <Button disabled={redeeming || code.trim().length < 4} onClick={() => void redeemCode()}>{redeeming ? 'Memproses…' : 'Gunakan kode'}</Button>
            </section>

            <section className="my-6 grid gap-4 rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-950 lg:grid-cols-[minmax(240px,1fr)_auto] lg:items-center">
              <div className="relative"><Search className="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-zinc-400" /><Input value={search} onChange={(event) => { setSearch(event.target.value); setCurrentPage(1); }} placeholder="Cari Program, Batch, atau tag" className="min-h-11 pl-9" /></div>
              <div className="flex gap-2 overflow-x-auto pb-1">{filters.map((filter) => <Button key={filter.label} variant={status === filter.value && !archived ? 'default' : 'outline'} size="sm" className="min-h-11 shrink-0" onClick={() => { setStatus(filter.value); setArchived(false); setCurrentPage(1); }}>{filter.label}</Button>)}<Button variant={archived ? 'default' : 'outline'} size="sm" className="min-h-11 shrink-0" onClick={() => { setArchived(true); setStatus(undefined); setCurrentPage(1); }}>Arsip ({summary.ARCHIVED ?? 0})</Button></div>
            </section>

            {error && <div role="alert" className="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700 dark:border-red-950 dark:bg-red-950/40 dark:text-red-300">{error}</div>}
            {loading && accesses.length === 0 ? <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">{[1, 2, 3].map((item) => <div key={item} className="h-80 animate-pulse rounded-2xl bg-zinc-100 dark:bg-zinc-900" />)}</div> : accesses.length === 0 ? (
              <div className="grid min-h-80 place-items-center rounded-2xl border border-dashed border-zinc-300 p-8 text-center dark:border-zinc-700"><div><BookOpen className="mx-auto mb-4 size-10 text-zinc-400" /><h2 className="text-xl font-semibold">{archived ? 'Arsip masih kosong' : 'Belum ada enrollment'}</h2><p className="mx-auto mt-2 max-w-md text-sm text-zinc-500">{archived ? 'Kartu yang Anda arsipkan akan tampil di sini.' : 'Temukan Program di katalog atau gunakan kode enrollment yang diberikan admin.'}</p>{!archived && <Button asChild className="mt-5"><Link href="/programs">Jelajahi Program</Link></Button>}</div></div>
            ) : <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">{accesses.map((access) => <AccessCard key={access.id} access={access} onArchive={handleArchive} onRestore={handleRestore} />)}</div>}

            {error && (
              <div
                role="alert"
                className="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700 dark:border-red-950 dark:bg-red-950/40 dark:text-red-300"
              >
                {error}
              </div>
            )}

            {loading && activeAccesses.length === 0 && archivedAccesses.length === 0 ? (
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 lg:gap-5">
                {[1, 2, 3, 4, 5, 6].map((item) => (
                  <div
                    key={item}
                    className="h-64 animate-pulse rounded-2xl bg-zinc-100 dark:bg-zinc-900"
                  />
                ))}
              </div>
            ) : paginatedAccesses.length > 0 ? (
              view === 'grid' ? (
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 lg:gap-5">
                  {paginatedAccesses.map((access) => (
                    <AccessCard
                      key={access.id}
                      access={access}
                      onArchive={handleArchive}
                      onRestore={handleRestore}
                    />
                  ))}
                </div>
              ) : (
                <>
                  {/* Desktop & Tablet Table View — clean & aligned with Detail Program + Archive */}
                  <div className="hidden overflow-hidden rounded-2xl border border-border bg-card md:block">
                    <div className="overflow-x-auto">
                      <table className="w-full border-collapse text-left text-sm">
                        <thead>
                          <tr className="border-b border-border bg-muted/40 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                            <th className="min-w-[280px] px-5 py-3">
                              <button
                                type="button"
                                onClick={() => toggleColumnSort('name')}
                                className="inline-flex items-center gap-1.5 whitespace-nowrap transition-colors hover:text-foreground"
                              >
                                Program {renderSortIcon('name')}
                              </button>
                            </th>
                            <th className="whitespace-nowrap px-4 py-3">Status</th>
                            <th className="w-[155px] whitespace-nowrap px-4 py-3">
                              <button
                                type="button"
                                onClick={() => toggleColumnSort('progress')}
                                className="inline-flex items-center gap-1.5 whitespace-nowrap transition-colors hover:text-foreground"
                              >
                                Progress {renderSortIcon('progress')}
                              </button>
                            </th>
                            <th className="whitespace-nowrap px-5 py-3 text-right">Aksi</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-border/70">
                          {paginatedAccesses.map((access) => {
                            const isArchived = Boolean(access.archived_at);
                            const coverSrc = access.program.cover_url || access.program.thumbnail_url;
                            const tagLabels = Array.from(
                              new Set(
                                [
                                  access.program.category_type,
                                  ...(access.program.tags?.slice(0, 2).map((t) => t.name) ?? []),
                                ].filter((v): v is string => Boolean(v))
                              )
                            );
                            return (
                              <tr
                                key={access.id}
                                className="align-middle transition-colors hover:bg-muted/30"
                              >
                                <td className="max-w-[440px] px-5 py-3.5">
                                  <div className="flex items-center gap-3.5">
                                    <Link
                                      href={`/workspace/accesses/${access.id}`}
                                      className={`block size-12 shrink-0 overflow-hidden rounded-xl bg-gradient-to-br ${getCoverTone(access.program.category_type)}`}
                                    >
                                      {coverSrc ? (
                                        <img
                                          src={coverSrc}
                                          alt={access.program.name}
                                          className="size-full object-cover"
                                        />
                                      ) : (
                                        <div className="grid size-full place-items-center text-muted-foreground/50">
                                          <BookOpen className="size-5" strokeWidth={1.5} />
                                        </div>
                                      )}
                                    </Link>
                                    <div className="min-w-0 flex-1">
                                      <Link
                                        href={`/workspace/accesses/${access.id}`}
                                        className="block truncate font-semibold text-foreground transition-colors hover:text-primary"
                                      >
                                        {access.program.name}
                                      </Link>
                                      {tagLabels.length > 0 && (
                                        <p className="mt-0.5 truncate text-[11px] font-medium text-muted-foreground">
                                          {tagLabels.join(' · ')}
                                        </p>
                                      )}
                                      <p className="mt-0.5 truncate text-xs text-muted-foreground">
                                        {access.program.short_description ||
                                          'Akses materi, jadwal, dan evaluasi program Anda.'}
                                      </p>
                                    </div>
                                  </div>
                                </td>
                                <td className="whitespace-nowrap px-4 py-3.5">
                                  <Badge
                                    variant="outline"
                                    className={`text-[11px] font-medium ${getStatusBadgeClass(access.status, isArchived)}`}
                                  >
                                    {getStatusText(access.status, isArchived)}
                                  </Badge>
                                </td>
                                <td className="px-4 py-3.5">
                                  <div className="flex items-center gap-2.5">
                                    <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-secondary">
                                      <div
                                        className="h-full rounded-full bg-primary transition-all duration-300"
                                        style={{ width: `${access.progress.percent}%` }}
                                      />
                                    </div>
                                    <span className="w-9 text-right text-xs font-medium tabular-nums text-muted-foreground">
                                      {access.progress.percent}%
                                    </span>
                                  </div>
                                </td>
                                <td className="whitespace-nowrap px-5 py-3.5 text-right">
                                  <div className="inline-flex items-center gap-1.5">
                                    <Button
                                      asChild
                                      size="sm"
                                      className="h-8 rounded-lg px-3 text-xs font-medium"
                                    >
                                      <Link href={`/workspace/accesses/${access.id}`}>
                                        Detail Program
                                      </Link>
                                    </Button>
                                    {isArchived ? (
                                      <Button
                                        variant="outline"
                                        size="icon"
                                        className="size-8 rounded-lg"
                                        title="Pulihkan ke daftar utama"
                                        aria-label={`Pulihkan ${access.program.name}`}
                                        onClick={() => void handleRestore(access.id)}
                                      >
                                        <RotateCcw className="size-3.5" />
                                      </Button>
                                    ) : (
                                      <Button
                                        variant="outline"
                                        size="icon"
                                        className="size-8 rounded-lg text-muted-foreground hover:text-foreground"
                                        title="Arsipkan program"
                                        aria-label={`Arsipkan ${access.program.name}`}
                                        onClick={() => void handleArchive(access.id)}
                                      >
                                        <Archive className="size-3.5" />
                                      </Button>
                                    )}
                                  </div>
                                </td>
                              </tr>
                            );
                          })}
                        </tbody>
                      </table>
                    </div>
                  </div>

                  {/* Mobile Compact Horizontal List View */}
                  <div className="grid gap-2.5 md:hidden">
                    {paginatedAccesses.map((access) => {
                      const isArchived = Boolean(access.archived_at);
                      const coverSrc = access.program.cover_url || access.program.thumbnail_url;
                      const tagLabels = Array.from(
                        new Set(
                          [
                            access.program.category_type,
                            ...(access.program.tags?.slice(0, 2).map((t) => t.name) ?? []),
                          ].filter((v): v is string => Boolean(v))
                        )
                      );
                      return (
                        <Card
                          key={access.id}
                          className="overflow-hidden rounded-2xl border-border bg-card shadow-none"
                        >
                          <CardContent className="flex items-start gap-3 p-3">
                            <Link
                              href={`/workspace/accesses/${access.id}`}
                              className={`block size-16 shrink-0 overflow-hidden rounded-xl bg-gradient-to-br ${getCoverTone(access.program.category_type)}`}
                            >
                              {coverSrc ? (
                                <img
                                  src={coverSrc}
                                  alt={access.program.name}
                                  className="size-full object-cover"
                                />
                              ) : (
                                <div className="grid size-full place-items-center text-muted-foreground/50">
                                  <BookOpen className="size-6" strokeWidth={1.5} />
                                </div>
                              )}
                            </Link>
                            <div className="min-w-0 flex-1 space-y-1.5">
                              <Link
                                href={`/workspace/accesses/${access.id}`}
                                className="line-clamp-2 text-sm font-semibold leading-snug text-foreground hover:text-primary"
                              >
                                {access.program.name}
                              </Link>
                              {tagLabels.length > 0 && (
                                <p className="truncate text-[10px] font-medium text-muted-foreground">
                                  {tagLabels.join(' · ')}
                                </p>
                              )}
                              <p className="line-clamp-1 text-[11px] text-muted-foreground">
                                {access.program.short_description ||
                                  'Akses materi, jadwal, dan evaluasi program.'}
                              </p>
                              <div className="grid grid-cols-[1fr_auto] items-center gap-1.5 pt-1">
                                <Button
                                  asChild
                                  size="sm"
                                  className="h-8 w-full rounded-lg text-[11px] font-medium"
                                >
                                  <Link href={`/workspace/accesses/${access.id}`}>
                                    Detail Program
                                  </Link>
                                </Button>
                                {isArchived ? (
                                  <Button
                                    variant="outline"
                                    size="icon"
                                    className="size-8 shrink-0 rounded-lg"
                                    title="Pulihkan ke daftar utama"
                                    aria-label={`Pulihkan ${access.program.name}`}
                                    onClick={() => void handleRestore(access.id)}
                                  >
                                    <RotateCcw className="size-3.5" />
                                  </Button>
                                ) : (
                                  <Button
                                    variant="outline"
                                    size="icon"
                                    className="size-8 shrink-0 rounded-lg text-muted-foreground hover:text-foreground"
                                    title="Arsipkan program"
                                    aria-label={`Arsipkan ${access.program.name}`}
                                    onClick={() => void handleArchive(access.id)}
                                  >
                                    <Archive className="size-3.5" />
                                  </Button>
                                )}
                              </div>
                            </div>
                          </CardContent>
                        </Card>
                      );
                    })}
                  </div>
                </>
              )
            ) : (
              <div className="grid min-h-72 place-items-center rounded-2xl border border-dashed border-border bg-card/50 p-8 text-center">
                <div>
                  <BookOpen className="mx-auto mb-4 size-10 text-muted-foreground" />
                  <h2 className="text-lg font-semibold text-foreground">
                    {statusFilter === 'ARCHIVED'
                      ? 'Arsip masih kosong'
                      : hasAnyFilter
                        ? 'Program tidak ditemukan'
                        : 'Belum ada enrollment'}
                  </h2>
                  <p className="mx-auto mt-1.5 max-w-md text-sm text-muted-foreground">
                    {statusFilter === 'ARCHIVED'
                      ? 'Kartu program yang Anda arsipkan akan tampil di sini.'
                      : hasAnyFilter
                        ? 'Buka panel kiri bawah untuk mengubah pencarian, status, kategori, atau tag.'
                        : 'Temukan Program di katalog untuk mulai belajar.'}
                  </p>
                  <div className="mt-4 flex flex-wrap items-center justify-center gap-2">
                    {hasAnyFilter && (
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={resetAllFilters}
                      >
                        <RotateCcw className="mr-2 size-4" />
                        Reset filter
                      </Button>
                    )}
                    {!hasAnyFilter && (
                      <Button asChild size="sm">
                        <Link href="/programs">Jelajahi Program</Link>
                      </Button>
                    )}
                  </div>
                </div>
              </div>
            )}

            {/* Pagination (matching /programs, /store, /orders & /wallet) */}
            {filteredAndSorted.length > 0 && (
              <nav
                aria-label="Navigasi halaman My Programs"
                className="mt-8 flex flex-col gap-4 border-t border-border pt-5 sm:flex-row sm:items-center sm:justify-between md:pl-16"
              >
                <div className="flex flex-wrap items-center justify-between gap-3 sm:justify-start">
                  <p className="text-xs text-muted-foreground tabular-nums sm:text-sm">
                    Menampilkan <span className="font-medium text-foreground">{startIndex + 1}</span>–
                    <span className="font-medium text-foreground">{endIndex}</span> dari{' '}
                    <span className="font-medium text-foreground">{filteredAndSorted.length}</span>{' '}
                    program
                  </p>

                  <div className="flex items-center gap-2">
                    <span className="whitespace-nowrap text-xs text-muted-foreground">
                      Per halaman:
                    </span>
                    <Select
                      value={String(perPage)}
                      onValueChange={(value) => setPerPage(Number(value))}
                    >
                      <SelectTrigger
                        aria-label="Jumlah program per halaman"
                        className="h-9 w-[76px] bg-card text-xs tabular-nums"
                      >
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent className="border-border bg-popover text-popover-foreground">
                        {PAGE_SIZE_OPTIONS.map((size) => (
                          <SelectItem key={size} value={String(size)} className="text-xs tabular-nums">
                            {size}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                </div>

                <div className="flex items-center justify-between gap-2 sm:justify-end">
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={safePage <= 1 || loading}
                    onClick={() => handlePageChange(safePage - 1)}
                    className="min-h-11 gap-1 px-3.5 text-xs sm:min-h-9"
                  >
                    <ChevronLeft className="size-4" />
                    Prev
                  </Button>

                  <span className="px-2 text-xs font-medium text-muted-foreground tabular-nums sm:hidden">
                    Hal {safePage} / {totalPages}
                  </span>

                  <div className="hidden items-center gap-1 sm:flex">
                    {visiblePageNumbers.map((pageNum) => {
                      const isActive = pageNum === safePage;
                      return (
                        <Button
                          key={pageNum}
                          type="button"
                          variant={isActive ? 'default' : 'outline'}
                          size="icon"
                          disabled={loading}
                          aria-current={isActive ? 'page' : undefined}
                          onClick={() => handlePageChange(pageNum)}
                          className="size-9 text-xs tabular-nums"
                        >
                          {pageNum}
                        </Button>
                      );
                    })}
                  </div>

                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={safePage >= totalPages || loading}
                    onClick={() => handlePageChange(safePage + 1)}
                    className="min-h-11 gap-1 px-3.5 text-xs sm:min-h-9"
                  >
                    Next
                    <ChevronRight className="size-4" />
                  </Button>
                </div>
              </nav>
            )}

            {/* Mobile Backdrop */}
            <AnimatePresence>
              {openPanel && (
                <motion.div
                  initial={{ opacity: 0 }}
                  animate={{ opacity: 1 }}
                  exit={{ opacity: 0 }}
                  transition={{ duration: 0.15 }}
                  className="fixed inset-0 z-30 bg-black/25 backdrop-blur-[1px] md:hidden"
                  aria-hidden="true"
                  onClick={() => setOpenPanel(null)}
                />
              )}
            </AnimatePresence>

            {/* Bottom-Left Floating Dock & Panels (matching /programs & /orders) */}
            <div
              ref={floatingDockRef}
              aria-label="Panel pencarian, status, kategori, dan tag My Programs"
              className="fixed bottom-[76px] left-3 z-40 md:bottom-6 md:left-6"
            >
              <AnimatePresence>
                {openPanel && (
                  <motion.div
                    key={openPanel}
                    initial={{ opacity: 0, y: 10, scale: 0.98 }}
                    animate={{ opacity: 1, y: 0, scale: 1 }}
                    exit={{ opacity: 0, y: 10, scale: 0.98 }}
                    transition={{ duration: 0.16, ease: [0.22, 1, 0.36, 1] }}
                    className={`absolute bottom-full left-0 mb-3 flex max-h-[68vh] flex-col overflow-hidden rounded-2xl border border-border bg-card/98 shadow-2xl backdrop-blur-md md:bottom-0 md:left-full md:mb-0 md:ml-3 md:max-h-[78vh] ${
                      openPanel === 'A'
                        ? 'w-[calc(100vw-24px)] max-w-[360px] md:w-[340px]'
                        : openPanel === 'B'
                          ? 'w-[calc(100vw-24px)] max-w-[400px] md:w-[370px]'
                          : 'w-[calc(100vw-24px)] max-w-[420px] md:w-[390px]'
                    }`}
                  >
                    {/* Panel Header */}
                    <div className="flex shrink-0 items-center justify-between gap-2 border-b border-border bg-muted/30 px-4 py-3">
                      <div className="flex items-center gap-2.5">
                        <span
                          className={`flex size-7 items-center justify-center rounded-lg ${
                            openPanel === 'A'
                              ? 'bg-primary/10 text-primary'
                              : openPanel === 'B'
                                ? 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400'
                                : 'bg-amber-500/10 text-amber-600 dark:text-amber-400'
                          }`}
                        >
                          {openPanel === 'A' && <Search className="size-4" />}
                          {openPanel === 'B' && <SlidersHorizontal className="size-4" />}
                          {openPanel === 'C' && <Tag className="size-4" />}
                        </span>
                        <div>
                          <h3 className="text-sm font-semibold leading-tight text-foreground">
                            {openPanel === 'A'
                              ? 'Cari Program'
                              : openPanel === 'B'
                                ? 'Status, Arsip & Kategori'
                                : 'Filter Tag'}
                          </h3>
                          <p className="text-[11px] leading-tight text-muted-foreground">
                            {openPanel === 'A'
                              ? 'Nama program, batch, topik, atau tag'
                              : openPanel === 'B'
                                ? 'Status enrollment, arsip, tipe & mode'
                                : 'Pilih tag per kelompok'}
                          </p>
                        </div>
                      </div>
                      <button
                        type="button"
                        onClick={() => setOpenPanel(null)}
                        aria-label="Tutup panel"
                        className="flex size-8 items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                      >
                        <X className="size-4" />
                      </button>
                    </div>

                    {/* Panel Body */}
                    <div className="overflow-y-auto p-4">
                      {openPanel === 'A' && (
                        <div className="relative">
                          <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                          <Input
                            ref={searchInputRef}
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            onKeyDown={(e) => {
                              if (e.key === 'Enter') setOpenPanel(null);
                            }}
                            placeholder="Ketik nama program, batch, atau tag..."
                            className="h-10 rounded-xl bg-background pl-9 pr-9 text-sm"
                          />
                          {search && (
                            <button
                              type="button"
                              onClick={() => setSearch('')}
                              aria-label="Hapus kata kunci"
                              className="absolute right-2 top-1/2 flex size-7 -translate-y-1/2 items-center justify-center rounded-lg text-muted-foreground hover:bg-muted hover:text-foreground"
                            >
                              <X className="size-3.5" />
                            </button>
                          )}
                        </div>
                      )}

                      {openPanel === 'B' && (
                        <div className="space-y-4">
                          {/* Status & Arsip with live stats inside floating panel */}
                          <div>
                            <div className="mb-2 flex items-center gap-2">
                              <span className="size-2 rounded-[2px] bg-emerald-500" aria-hidden="true" />
                              <span className="text-xs font-semibold text-emerald-700 dark:text-emerald-300">
                                Status &amp; Arsip
                              </span>
                            </div>
                            <div className="grid grid-cols-2 gap-1.5">
                              {(
                                ['ACTIVE', 'WAITING', 'COMPLETED', 'ALL', 'ARCHIVED'] as const
                              ).map((key) => {
                                const isActive = statusFilter === key;
                                return (
                                  <button
                                    key={key}
                                    type="button"
                                    onClick={() => setStatusFilter(key)}
                                    className={`flex h-9 items-center justify-between gap-2 rounded-lg border px-2.5 text-xs font-medium transition-colors ${
                                      isActive
                                        ? key === 'ARCHIVED'
                                          ? 'border-zinc-700 bg-zinc-700 text-white dark:border-zinc-300 dark:bg-zinc-200 dark:text-zinc-950'
                                          : 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-background text-foreground hover:bg-muted'
                                    }`}
                                  >
                                    <span className="flex items-center gap-1.5 truncate">
                                      {key === 'ARCHIVED' && <Archive className="size-3 shrink-0" />}
                                      {STATUS_LABELS[key]}
                                    </span>
                                    <span
                                      className={`inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[10px] font-semibold tabular-nums ${
                                        isActive
                                          ? 'bg-black/15 text-current dark:bg-white/20'
                                          : 'bg-muted text-muted-foreground'
                                      }`}
                                    >
                                      {statusCounts[key]}
                                      {isActive && <Check className="size-2.5" />}
                                    </span>
                                  </button>
                                );
                              })}
                            </div>
                          </div>

                          <div className="h-px bg-border/70" />

                          {/* Reuse exact CategoryFilterContent from /programs */}
                          <CategoryFilterContent
                            selectedCategory={selectedCategory}
                            selectedMode={selectedMode}
                            onToggleCategory={(cat) =>
                              setSelectedCategory((prev) => (prev === cat ? null : cat))
                            }
                            onToggleMode={(mode) =>
                              setSelectedMode((prev) => (prev === mode ? null : mode))
                            }
                            compact
                          />
                        </div>
                      )}

                      {openPanel === 'C' && (
                        <TagFilterContent
                          tags={combinedTags}
                          selectedTag={selectedTag}
                          onSelectTag={(code) => {
                            setSelectedTag(code);
                            setOpenPanel(null);
                          }}
                          compact
                        />
                      )}
                    </div>

                    {/* Footer */}
                    <div className="flex shrink-0 items-center justify-between gap-2 border-t border-border bg-muted/20 px-4 py-2.5">
                      <span className="text-xs text-muted-foreground tabular-nums">
                        <strong className="font-semibold text-foreground">
                          {filteredAndSorted.length}
                        </strong>{' '}
                        program cocok
                      </span>
                      <div className="flex items-center gap-1.5">
                        {((openPanel === 'A' && searchActive) ||
                          (openPanel === 'B' && categoryPanelActiveCount > 0) ||
                          (openPanel === 'C' && tagActiveCount > 0)) && (
                          <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => {
                              if (openPanel === 'A') setSearch('');
                              else if (openPanel === 'B') {
                                setStatusFilter('ACTIVE');
                                setSelectedCategory(null);
                                setSelectedMode(null);
                              } else {
                                setSelectedTag(null);
                              }
                            }}
                            className="h-8 px-2.5 text-xs text-muted-foreground hover:text-foreground"
                          >
                            Reset
                          </Button>
                        )}
                        <Button
                          type="button"
                          size="sm"
                          onClick={() => setOpenPanel(null)}
                          className="h-8 rounded-lg px-3 text-xs"
                        >
                          {openPanel === 'A' ? 'Lihat hasil' : 'Terapkan'}
                        </Button>
                      </div>
                    </div>
                  </motion.div>
                )}
              </AnimatePresence>

              {/* Vertical Trigger Dock */}
              <div className="flex flex-col items-stretch gap-1 rounded-2xl border border-border/90 bg-card/95 p-1.5 shadow-lg backdrop-blur-md">
                <button
                  type="button"
                  onClick={() => setOpenPanel((prev) => (prev === 'A' ? null : 'A'))}
                  aria-expanded={openPanel === 'A'}
                  aria-label="Cari program"
                  title="Cari program"
                  className={`group relative flex h-10 min-w-10 items-center justify-center rounded-xl px-2.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ${
                    openPanel === 'A' || searchActive
                      ? 'bg-primary text-primary-foreground shadow-sm'
                      : 'text-foreground hover:bg-muted'
                  }`}
                >
                  {openPanel === 'A' ? (
                    <X className="size-4 shrink-0" />
                  ) : (
                    <Search className="size-4 shrink-0" />
                  )}
                  <span
                    className={`overflow-hidden whitespace-nowrap transition-all duration-200 ${
                      openPanel === 'A'
                        ? 'ml-2 max-w-[72px] opacity-100'
                        : 'ml-0 max-w-0 opacity-0 md:group-hover:ml-2 md:group-hover:max-w-[72px] md:group-hover:opacity-100'
                    }`}
                  >
                    Cari
                  </span>
                  {searchActive && openPanel !== 'A' && (
                    <span className="absolute right-1.5 top-1.5 size-2 rounded-full bg-emerald-400 ring-2 ring-primary" />
                  )}
                </button>

                <div className="mx-2 h-px bg-border/70" aria-hidden="true" />

                <button
                  type="button"
                  onClick={() => setOpenPanel((prev) => (prev === 'B' ? null : 'B'))}
                  aria-expanded={openPanel === 'B'}
                  aria-label="Filter status, arsip, dan kategori"
                  title="Status, Arsip & Kategori"
                  className={`group relative flex h-10 min-w-10 items-center justify-center rounded-xl px-2.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ${
                    openPanel === 'B' || categoryPanelActiveCount > 0
                      ? 'bg-indigo-600 text-white shadow-sm dark:bg-indigo-500'
                      : 'text-foreground hover:bg-muted'
                  }`}
                >
                  {openPanel === 'B' ? (
                    <X className="size-4 shrink-0" />
                  ) : (
                    <SlidersHorizontal className="size-4 shrink-0" />
                  )}
                  <span
                    className={`overflow-hidden whitespace-nowrap transition-all duration-200 ${
                      openPanel === 'B'
                        ? 'ml-2 max-w-[72px] opacity-100'
                        : 'ml-0 max-w-0 opacity-0 md:group-hover:ml-2 md:group-hover:max-w-[72px] md:group-hover:opacity-100'
                    }`}
                  >
                    Kategori
                  </span>
                  {categoryPanelActiveCount > 0 && openPanel !== 'B' && (
                    <span className="absolute right-1 top-1 inline-flex size-4 items-center justify-center rounded-full bg-white text-[9px] font-bold text-indigo-700 tabular-nums shadow-sm dark:bg-zinc-950 dark:text-indigo-300">
                      {categoryPanelActiveCount}
                    </span>
                  )}
                </button>

                <div className="mx-2 h-px bg-border/70" aria-hidden="true" />

                <button
                  type="button"
                  onClick={() => setOpenPanel((prev) => (prev === 'C' ? null : 'C'))}
                  aria-expanded={openPanel === 'C'}
                  aria-label="Filter tag"
                  title="Filter tag per kelompok"
                  className={`group relative flex h-10 min-w-10 items-center justify-center rounded-xl px-2.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ${
                    openPanel === 'C' || tagActiveCount > 0
                      ? 'bg-amber-600 text-white shadow-sm dark:bg-amber-500 dark:text-zinc-950'
                      : 'text-foreground hover:bg-muted'
                  }`}
                >
                  {openPanel === 'C' ? (
                    <X className="size-4 shrink-0" />
                  ) : (
                    <Tag className="size-4 shrink-0" />
                  )}
                  <span
                    className={`overflow-hidden whitespace-nowrap transition-all duration-200 ${
                      openPanel === 'C'
                        ? 'ml-2 max-w-[72px] opacity-100'
                        : 'ml-0 max-w-0 opacity-0 md:group-hover:ml-2 md:group-hover:max-w-[72px] md:group-hover:opacity-100'
                    }`}
                  >
                    Tag
                  </span>
                  {tagActiveCount > 0 && openPanel !== 'C' && (
                    <span className="absolute right-1 top-1 inline-flex size-4 items-center justify-center rounded-full bg-white text-[9px] font-bold text-amber-800 tabular-nums shadow-sm dark:bg-zinc-950 dark:text-amber-400">
                      {tagActiveCount}
                    </span>
                  )}
                </button>
              </div>
            </div>
          </>
        )}
      </main>
    </ProtectedRoute>
  );
}
