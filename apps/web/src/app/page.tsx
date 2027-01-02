'use client';

import React, { useEffect, useRef, useState } from 'react';
import Link from 'next/link';
import { motion } from 'framer-motion';
import {
  ArrowRight,
  BookOpen,
  Calendar,
  CheckCircle2,
  FileText,
  PenTool,
  PlayCircle,
  ShieldCheck,
  Sparkles,
  Star,
  Trophy,
  User,
  Users,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useSalesStore } from '@/store/useSalesStore';
import { useAuthStore } from '@/store/useAuthStore';
import { apiClient } from '@/lib/api';
import { sanitizeSafeUrl } from '@/lib/safe-html';
import { cn } from '@/lib/utils';
import ProgramCard from '@/components/programs/ProgramCard';
import { ProgramCardSkeleton } from '@/components/programs/ProgramCardSkeleton';
import { GlassCard } from '@/components/ui/glass-card';
import { AnimatedButton } from '@/components/ui/animated-button';
import { CustomCodeSection } from '@/components/landing/CustomCodeSection';
import { DEFAULT_LANDING_SECTIONS, type LandingSection } from '@/lib/landing-layout';
import type { Program } from '@/types/sales';

type PublicLink = {
  label: string;
  url: string;
  source_type?: string;
  is_external?: boolean;
};

function formatPostDate(iso?: string): string {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
}

function renderFeatureIcon(name?: string) {
  if (name === 'Users') return Users;
  if (name === 'Trophy') return Trophy;
  if (name === 'Sparkles') return Sparkles;
  return BookOpen;
}

function renderStatIcon(name?: string) {
  if (name === 'Users') return Users;
  if (name === 'Star') return Star;
  if (name === 'ShieldCheck') return ShieldCheck;
  return PlayCircle;
}

function SmartActionLink({
  link,
  children,
  className,
}: {
  link?: PublicLink | null;
  children: React.ReactNode;
  className?: string;
}) {
  const safeUrl = sanitizeSafeUrl(link?.url, '/');
  const isExternal = /^https?:\/\//i.test(safeUrl);
  if (isExternal) {
    return (
      <a href={safeUrl} target="_blank" rel="noopener noreferrer" className={className}>
        {children}
      </a>
    );
  }
  return (
    <Link href={safeUrl} className={className}>
      {children}
    </Link>
  );
}

export default function HomePage() {
  const { programs, fetchPrograms, isLoading } = useSalesStore();
  const { isAuthenticated } = useAuthStore();
  const [mounted, setMounted] = useState(false);
  const [sections, setSections] = useState<LandingSection[]>(DEFAULT_LANDING_SECTIONS);
  const fetchedRef = useRef(false);

  useEffect(() => {
    setMounted(true);
  }, []);

  useEffect(() => {
    if (!fetchedRef.current) {
      fetchedRef.current = true;
      fetchPrograms();
      apiClient.publicLandingLayout
        .get()
        .then((res) => {
          const remoteSections = res?.data?.sections;
          if (Array.isArray(remoteSections)) {
            setSections(
              remoteSections.length
                ? remoteSections.filter((section: LandingSection) => section.enabled !== false)
                : DEFAULT_LANDING_SECTIONS
            );
          }
          const branding = res?.data?.branding;
          if (branding && typeof document !== 'undefined') {
            if (branding.site_name) {
              document.title = branding.tagline
                ? `${branding.site_name} — ${branding.tagline}`
                : branding.site_name;
            }
            const safeFav = sanitizeSafeUrl(branding.favicon_url, '');
            if (safeFav && safeFav !== '#') {
              let iconLink = document.querySelector<HTMLLinkElement>('link[rel="icon"]');
              if (!iconLink) {
                iconLink = document.createElement('link');
                iconLink.rel = 'icon';
                document.head.appendChild(iconLink);
              }
              iconLink.href = safeFav;
            }
          }
        })
        .catch(() => {
          // Keep the shared default sections when the public layout is unavailable.
        });
    }
  }, [fetchPrograms]);

  const renderSection = (section: LandingSection, isCompact: boolean) => {
    const d = section.data || {};
    const containerCls = isCompact ? 'w-full h-full' : 'container mx-auto max-w-full px-4 md:px-12';

    if (section.type === 'hero') {
      const heroTemplate = d.template || 'centered';
      const heroMotion = d.motion || 'fade_up';
      return (
        <section
          key={section.id}
          className={cn(
            'relative flex flex-col gap-6',
            heroTemplate === 'split' ? 'items-start text-left' : 'items-center text-center',
            heroTemplate === 'immersive' && 'rounded-3xl bg-gradient-to-br from-primary/15 via-background to-chart-3/10 py-10 md:py-16',
            isCompact ? 'h-full justify-center rounded-2xl border border-border bg-card p-6 md:p-8' : 'px-4'
          )}
        >
          <motion.div
            initial={heroMotion === 'none' ? false : { opacity: 0, ...(heroMotion === 'slide_in' ? { x: 24 } : { y: 20 }) }}
            animate={{ opacity: 1, x: 0, y: 0 }}
            transition={{ duration: 0.5 }}
            className={cn(
              'max-w-4xl',
              heroTemplate === 'split' && !isCompact && 'grid items-center gap-8 md:max-w-6xl md:grid-cols-[1.2fr_0.8fr]'
            )}
          >
            <div className={cn(heroTemplate === 'split' && !isCompact && 'max-w-2xl')}>
            {d.badge_text && (
              <div className="mb-5 inline-flex items-center rounded-full border border-white/10 bg-white/5 px-3 py-1 text-xs font-semibold text-primary shadow-lg backdrop-blur-md">
                <Sparkles className="mr-2 h-3 w-3" />
                {d.badge_text}
              </div>
            )}
            <h1
              className={cn(
                'pb-3 font-bold tracking-tighter text-foreground drop-shadow-sm',
                isCompact ? 'text-2xl md:text-3xl' : 'text-4xl md:text-6xl lg:text-7xl'
              )}
            >
              {d.headline || 'Bangun Karir Impianmu Bersama'}{' '}
              {d.highlight_word && <span className="relative text-primary">{d.highlight_word}</span>}
            </h1>
            <p className={cn('mt-3 max-w-[700px] leading-relaxed text-muted-foreground', heroTemplate !== 'split' && 'mx-auto', isCompact ? 'text-sm md:text-base' : 'text-lg md:text-xl')}>
              {d.subheadline}
            </p>
            <div className={cn('mt-7 flex flex-col gap-3 sm:flex-row sm:flex-wrap', heroTemplate === 'split' ? 'justify-start' : 'justify-center')}>
              {d.primary_cta?.label && (
                <AnimatedButton size={isCompact ? 'default' : 'lg'} className={cn('rounded-full shadow-xl shadow-primary/20', isCompact ? 'h-10 px-6 text-sm' : 'h-12 px-8 text-base')} asChild>
                  <SmartActionLink link={d.primary_cta}>
                    {d.primary_cta.label} <ArrowRight className="ml-2 h-4 w-4" />
                  </SmartActionLink>
                </AnimatedButton>
              )}

              {(!mounted || !isAuthenticated) && d.secondary_cta?.label && (
                <Button size={isCompact ? 'default' : 'lg'} variant="outline" asChild className={cn('glass rounded-full border-white/20 hover:bg-white/10', isCompact ? 'h-10 px-6 text-sm' : 'h-12 px-8 text-base')}>
                  <SmartActionLink link={d.secondary_cta}>
                    {d.secondary_cta.label}
                  </SmartActionLink>
                </Button>
              )}
              {mounted && isAuthenticated && d.secondary_cta_auth?.label && (
                <Button size={isCompact ? 'default' : 'lg'} variant="outline" asChild className={cn('glass rounded-full border-white/20 hover:bg-white/10', isCompact ? 'h-10 px-6 text-sm' : 'h-12 px-8 text-base')}>
                  <SmartActionLink link={d.secondary_cta_auth}>
                    {d.secondary_cta_auth.label} <PenTool className="ml-2 h-4 w-4" />
                  </SmartActionLink>
                </Button>
              )}
            </div>

            {d.social_proof_text && !isCompact && (
              <div className="mt-12 flex items-center justify-center gap-8 text-muted-foreground opacity-70">
                <div className="flex items-center gap-2 font-semibold">
                  <div className="flex -space-x-2">
                    {[1, 2, 3, 4].map((i) => (
                      <div key={i} className="h-8 w-8 rounded-full border-2 border-background bg-zinc-300 dark:bg-zinc-800" />
                    ))}
                  </div>
                  <span className="ml-2">{d.social_proof_text}</span>
                </div>
              </div>
            )}
            </div>
            {heroTemplate === 'split' && !isCompact && (
              <div className="relative hidden min-h-72 overflow-hidden rounded-[2rem] border border-primary/20 bg-gradient-to-br from-primary/20 via-chart-3/10 to-background p-8 md:flex md:items-end">
                <div className="absolute right-8 top-8 flex size-24 items-center justify-center rounded-3xl border border-white/30 bg-background/70 text-primary shadow-xl backdrop-blur">
                  <Sparkles className="size-12" />
                </div>
                <div className="rounded-2xl border border-white/20 bg-background/80 p-5 shadow-lg backdrop-blur">
                  <p className="text-xs font-semibold uppercase tracking-wider text-primary">Belajar bersama Arkanin</p>
                  <p className="mt-2 text-xl font-bold">{d.social_proof_text || 'Bangun skill masa depan'}</p>
                </div>
              </div>
            )}
          </motion.div>
        </section>
      );
    }

    if (section.type === 'features') {
      const items = Array.isArray(d.items) ? d.items : [];
      return (
        <section key={section.id} className={isCompact ? 'w-full h-full' : 'container mx-auto w-full px-4 md:px-6'}>
          <div className={cn('grid grid-cols-1 gap-5', !isCompact && 'gap-8 md:grid-cols-3')}>
            {items.map((item: any, i: number) => {
              const Icon = renderFeatureIcon(item.icon);
              const accentClass =
                item.accent === 'chart-3'
                  ? 'bg-chart-3/10 text-chart-3'
                  : item.accent === 'chart-4'
                    ? 'bg-chart-4/10 text-chart-4'
                    : 'bg-chart-2/10 text-chart-2';
              return (
                <GlassCard
                  key={item.id || i}
                  className="flex flex-col items-center border border-zinc-200 p-6 text-center shadow-sm transition-transform duration-300 hover:-translate-y-1 dark:border-zinc-800"
                >
                  <div className={`mb-4 flex h-12 w-12 items-center justify-center rounded-xl backdrop-blur-md ${accentClass}`}>
                    <Icon className="h-6 w-6" />
                  </div>
                  <h3 className="mb-2 text-lg font-bold md:text-xl">{item.title}</h3>
                  <p className="text-sm leading-relaxed text-muted-foreground">{item.desc}</p>
                  {item.link?.label && (
                    <SmartActionLink
                      link={item.link}
                      className="mt-4 inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline"
                    >
                      {item.link.label} <ArrowRight className="size-3.5" />
                    </SmartActionLink>
                  )}
                </GlassCard>
              );
            })}
          </div>
        </section>
      );
    }

    if (section.type === 'featured_programs') {
      const limit = Math.min(10, Math.max(4, Number(d.limit || 4)));
      const featuredPrograms: Program[] = Array.isArray(d.programs)
        ? d.programs.slice(0, limit)
        : programs.slice(0, limit);
      return (
        <section key={section.id} className={containerCls}>
          <div className="mb-6 flex flex-col items-center justify-between gap-4 md:flex-row">
            <div className="text-center md:text-left">
              <h2 className={cn('mb-1.5 font-bold tracking-tight', isCompact ? 'text-xl' : 'text-3xl')}>
                {d.title || 'Program Unggulan'}
              </h2>
              <p className="text-sm text-muted-foreground">{d.subtitle}</p>
            </div>
            {d.cta?.label && (
              <Button variant="ghost" size={isCompact ? 'sm' : 'default'} className="group hover:bg-white/5" asChild>
                <SmartActionLink link={d.cta}>
                  {d.cta.label}
                  <ArrowRight className="ml-2 h-4 w-4 transition-transform group-hover:translate-x-1" />
                </SmartActionLink>
              </Button>
            )}
          </div>

          <div className={cn('grid gap-5', isCompact ? 'grid-cols-1' : 'sm:grid-cols-2 lg:grid-cols-4')}>
            {isLoading && !Array.isArray(d.programs) ? (
              [1, 2, 3, 4].slice(0, isCompact ? 2 : 4).map((n) => <ProgramCardSkeleton key={n} />)
            ) : featuredPrograms.length > 0 ? (
              featuredPrograms.map((program, index) => (
                <ProgramCard key={program.id} program={program} index={index} />
              ))
            ) : (
              <GlassCard className="col-span-full border-dashed py-12 text-center">
                <p className="text-muted-foreground">Belum ada program yang tersedia saat ini.</p>
              </GlassCard>
            )}
          </div>
        </section>
      );
    }

    if (section.type === 'exam_cta') {
      return (
        <section key={section.id} className={containerCls}>
          <GlassCard className={cn('group relative h-full overflow-hidden border border-zinc-200 bg-zinc-50 shadow-sm dark:border-zinc-800 dark:bg-zinc-900/50', isCompact ? 'p-6' : 'p-8 md:p-12')}>
            <div className="absolute inset-0 bg-primary/5 opacity-50 transition-opacity group-hover:opacity-70" />
            <div className="relative z-10 flex flex-col items-center justify-between gap-6 md:flex-row">
              <div className="max-w-2xl">
                <h2 className={cn('mb-3 font-bold', isCompact ? 'text-xl' : 'text-3xl')}>{d.title}</h2>
                <p className={cn('mb-5 text-muted-foreground', isCompact ? 'text-sm' : 'text-lg')}>{d.description}</p>
                {d.cta?.label && (
                  <div className="flex flex-wrap gap-4">
                    <AnimatedButton size={isCompact ? 'default' : 'lg'} className="border-none bg-primary text-primary-foreground shadow-sm hover:bg-primary/90" asChild>
                      <SmartActionLink link={d.cta}>
                        {d.cta.label} <PenTool className="ml-2 h-4 w-4" />
                      </SmartActionLink>
                    </AnimatedButton>
                  </div>
                )}
              </div>
              {!isCompact && (
                <div className="hidden md:block">
                  <Trophy className="h-32 w-32 text-yellow-400 drop-shadow-[0_0_15px_rgba(250,204,21,0.5)]" />
                </div>
              )}
            </div>
          </GlassCard>
        </section>
      );
    }

    if (section.type === 'benefits') {
      const items = Array.isArray(d.items) ? d.items : [];
      const stats = Array.isArray(d.stats) ? d.stats : [];
      return (
        <section
          key={section.id}
          className={cn(
            'glass w-full backdrop-blur-xl',
            isCompact
              ? 'h-full rounded-2xl border border-border bg-card p-6'
              : 'my-4 border-y border-white/10 bg-black/40 py-20'
          )}
        >
          <div className={cn(isCompact ? 'w-full' : 'container mx-auto max-w-5xl px-4 md:px-6')}>
            <div className={cn('grid items-center gap-8', !isCompact && 'gap-12 md:grid-cols-2')}>
              <div>
                <h2 className={cn('mb-5 font-bold', isCompact ? 'text-xl' : 'text-3xl md:text-4xl')}>{d.title}</h2>
                <div className="space-y-4">
                  {items.map((benefit: string, i: number) => (
                    <div key={i} className="flex items-center gap-3">
                      <div className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-green-500/20 text-green-500">
                        <CheckCircle2 className="h-4 w-4" />
                      </div>
                      <span className={isCompact ? 'text-sm' : 'text-lg'}>{benefit}</span>
                    </div>
                  ))}
                </div>
              </div>
              <div className="grid grid-cols-2 gap-3">
                {stats.map((st: any, i: number) => {
                  const StatIcon = renderStatIcon(st.icon);
                  return (
                    <GlassCard
                      key={st.id || i}
                      className={cn(
                        'flex flex-col items-center justify-center p-4 text-center transition-colors hover:bg-white/10',
                        !isCompact && 'aspect-square p-6',
                        !isCompact && i % 2 === 1 && 'translate-y-8'
                      )}
                    >
                      <StatIcon className={cn('mb-2 text-primary', isCompact ? 'h-6 w-6' : 'h-8 w-8')} />
                      <span className={cn('font-bold', isCompact ? 'text-lg' : 'text-2xl')}>{st.value}</span>
                      <span className="text-xs text-muted-foreground">{st.label}</span>
                    </GlassCard>
                  );
                })}
              </div>
            </div>
          </div>
        </section>
      );
    }

    if (section.type === 'content_showcase') {
      const pages = Array.isArray(d.pages) ? d.pages : [];
      if (pages.length === 0) return null;
      const isListStyle = d.display_style === 'list';

      return (
        <section key={section.id} className={containerCls}>
          <div className={cn('mb-6', isCompact ? 'text-left' : 'text-center md:text-left')}>
            <h2 className={cn('mb-1.5 font-bold tracking-tight', isCompact ? 'text-xl' : 'text-2xl md:text-3xl')}>
              {d.title || 'Informasi Penting'}
            </h2>
            {d.subtitle && <p className="text-sm text-muted-foreground md:text-base">{d.subtitle}</p>}
          </div>

          {isListStyle ? (
            <div className="divide-y divide-border overflow-hidden rounded-2xl border border-border bg-card shadow-sm">
              {pages.map((pg: any) => {
                const dateLabel = formatPostDate(pg.updated_at || pg.created_at);
                return (
                  <Link
                    key={pg.id}
                    href={`/${pg.slug}`}
                    className="group flex flex-col justify-between gap-3 p-5 transition-colors hover:bg-chart-3/5 sm:flex-row sm:items-center"
                  >
                    <div className="min-w-0 flex-1 space-y-1.5">
                      <div className="flex flex-wrap items-center gap-3 text-[11px] text-muted-foreground">
                        {dateLabel && (
                          <span className="inline-flex items-center gap-1">
                            <Calendar className="size-3 text-chart-3" /> {dateLabel}
                          </span>
                        )}
                        {pg.author_name && (
                          <span className="inline-flex items-center gap-1">
                            <User className="size-3 text-chart-3" /> {pg.author_name}
                          </span>
                        )}
                        <span className="font-mono text-chart-3">/{pg.slug}</span>
                      </div>
                      <h3 className="text-base font-bold text-foreground transition-colors group-hover:text-chart-3">
                        {pg.title}
                      </h3>
                      <p className="line-clamp-2 text-xs leading-relaxed text-muted-foreground sm:text-sm">
                        {pg.excerpt || `Buka artikel lengkap di /${pg.slug}`}
                      </p>
                    </div>
                    <span className="inline-flex shrink-0 items-center gap-1 text-xs font-semibold text-chart-3">
                      Baca <ArrowRight className="size-3.5 transition-transform group-hover:translate-x-1" />
                    </span>
                  </Link>
                );
              })}
            </div>
          ) : (
            <div className={cn('grid gap-5', isCompact ? 'grid-cols-1' : 'sm:grid-cols-2 lg:grid-cols-3')}>
              {pages.map((pg: any) => {
                const dateLabel = formatPostDate(pg.updated_at || pg.created_at);
                return (
                  <Link key={pg.id} href={`/${pg.slug}`} className="group block h-full">
                    <GlassCard className="flex h-full flex-col border border-border p-5 transition-colors group-hover:border-chart-3/50">
                      <div className="mb-3 flex items-center justify-between gap-2">
                        <div className="flex size-10 shrink-0 items-center justify-center rounded-xl border border-chart-3/30 bg-chart-3/10 text-chart-3">
                          <FileText className="size-5" />
                        </div>
                        {dateLabel && (
                          <span className="inline-flex items-center gap-1 text-[11px] text-muted-foreground">
                            <Calendar className="size-3" /> {dateLabel}
                          </span>
                        )}
                      </div>
                      <h3 className="text-base font-bold text-foreground group-hover:text-chart-3">{pg.title}</h3>
                      <p className="mt-1.5 line-clamp-2 text-xs leading-relaxed text-muted-foreground">
                        {pg.excerpt || `Buka halaman informasi /${pg.slug}`}
                      </p>
                      <div className="mt-auto flex items-center justify-between gap-2 pt-4">
                        <span className="truncate text-[11px] text-muted-foreground">
                          {pg.author_name || 'Tim Arkanin'}
                        </span>
                        <span className="inline-flex shrink-0 items-center gap-1 text-xs font-semibold text-chart-3">
                          Baca <ArrowRight className="size-3.5 transition-transform group-hover:translate-x-1" />
                        </span>
                      </div>
                    </GlassCard>
                  </Link>
                );
              })}
            </div>
          )}
        </section>
      );
    }

    if (section.type === 'banner') {
      const imageUrl = sanitizeSafeUrl(d.image_url, '');
      const bannerTemplate = d.template || 'full_width';
      return (
        <section
          key={section.id}
          className={cn(
            containerCls,
            bannerTemplate === 'square' && 'max-w-xl',
            'overflow-hidden rounded-3xl border border-border bg-card'
          )}
        >
          <div className={cn('grid items-center', bannerTemplate === 'square' ? 'gap-0' : 'md:grid-cols-2')}>
            {imageUrl && (
              <img
                src={imageUrl}
                alt=""
                className={cn('h-full w-full object-cover', bannerTemplate === 'square' ? 'aspect-square' : 'min-h-56')}
              />
            )}
            <div className={cn('p-6 md:p-10', !imageUrl && 'md:col-span-2')}>
              <h2 className={cn('font-bold tracking-tight', isCompact ? 'text-xl' : 'text-2xl md:text-3xl')}>{d.title}</h2>
              {d.description && <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">{d.description}</p>}
              {d.cta?.label && (
                <Button className="mt-5" asChild>
                  <SmartActionLink link={d.cta}>{d.cta.label}<ArrowRight className="ml-2 size-4" /></SmartActionLink>
                </Button>
              )}
            </div>
          </div>
        </section>
      );
    }

    if (section.type === 'content_columns') {
      const columns = Array.isArray(d.columns) ? d.columns.slice(0, 2) : [];
      return (
        <section key={section.id} className={containerCls}>
          {d.title && <h2 className="mb-6 text-2xl font-bold tracking-tight">{d.title}</h2>}
          <div className={cn('grid gap-5', columns.length > 1 && 'md:grid-cols-2')}>
            {columns.map((column: any, index: number) => {
              const imageUrl = sanitizeSafeUrl(column.image_url, '');
              return (
                <GlassCard key={index} className="overflow-hidden border border-border p-6">
                  {imageUrl && <img src={imageUrl} alt="" className="mb-4 max-h-64 w-full rounded-xl object-cover" />}
                  <h3 className="text-lg font-bold">{column.title}</h3>
                  <p className="mt-2 whitespace-pre-line text-sm leading-relaxed text-muted-foreground">{column.content}</p>
                </GlassCard>
              );
            })}
          </div>
        </section>
      );
    }

    if (section.type === 'custom_code') {
      return (
        <CustomCodeSection
          key={section.id}
          id={section.id}
          html={d.html}
          css={d.css}
          js={d.js}
          heightMode={d.height_mode === 'fixed' ? 'fixed' : 'auto'}
          minHeight={Number(d.min_height || 220)}
          className={containerCls}
        />
      );
    }

    return null;
  };

  // Group consecutive non-full sections into responsive 6-column rows
  const groupedBlocks: Array<{ kind: 'full'; section: LandingSection } | { kind: 'grid'; sections: LandingSection[] }> = [];
  for (const sec of sections) {
    const span = sec.column_span === 'half' || sec.column_span === 'third' ? sec.column_span : 'full';
    if (span === 'full') {
      groupedBlocks.push({ kind: 'full', section: sec });
    } else {
      const last = groupedBlocks[groupedBlocks.length - 1];
      if (last && last.kind === 'grid') {
        last.sections.push(sec);
      } else {
        groupedBlocks.push({ kind: 'grid', sections: [sec] });
      }
    }
  }

  return (
    <div className="relative min-h-screen w-full overflow-hidden">
      {/* Background */}
      <div className="fixed inset-0 -z-10 h-full w-full bg-background" />

      <div className="flex flex-col gap-16 pb-12 pt-24 md:gap-24 md:pb-20 md:pt-32">
        {groupedBlocks.map((block, bIdx) => {
          if (block.kind === 'full') {
            return renderSection(block.section, false);
          }
          return (
            <div key={`grid-row-${bIdx}`} className="container mx-auto max-w-full px-4 md:px-12">
              <div className="grid grid-cols-1 items-stretch gap-6 md:grid-cols-6">
                {block.sections.map((sec) => {
                  const colCls = sec.column_span === 'third' ? 'md:col-span-2' : 'md:col-span-3';
                  return (
                    <div key={sec.id} className={cn('min-w-0', colCls)}>
                      {renderSection(sec, true)}
                    </div>
                  );
                })}
              </div>
            </div>
          );
        })}
      </div>
    </div>
  );
}
