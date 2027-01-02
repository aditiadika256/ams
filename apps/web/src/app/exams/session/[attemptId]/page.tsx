'use client';

import React, { useEffect, useState, useCallback, useRef, use, useMemo } from 'react';
import { useRouter } from 'next/navigation';
import {
  AlertTriangle,
  ArrowDown,
  ArrowUp,
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  Clock,
  Coffee,
  Flag,
  Layers,
  Lock,
  Maximize2,
  PauseCircle,
  Send,
  ShieldAlert,
} from 'lucide-react';
import { useExamStore } from '@/store/useExamStore';
import { useAuthStore } from '@/store/useAuthStore';
import { apiClient } from '@/lib/api';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardFooter, CardHeader } from '@/components/ui/card';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner, PageLoader } from '@/components/ui/loaders';
import { Textarea } from '@/components/ui/textarea';
import { SafeHtmlRenderer } from '@/lib/safe-html';
import { cn } from '@/lib/utils';
import { alertActions } from '@/store/useAlertStore';
import { getErrorMessage } from '@/lib/get-error-message';
import {
  adoptLegacyExamAnswers,
  applyQueuedExamAnswers,
  cacheExamAttemptSnapshot,
  clearExamAttempt,
  ExamAnswersNeedReviewError,
  enqueueExamAnswer,
  flushExamAnswers,
  getQueuedExamAnswers,
  getPendingExamAnswerCount,
  getRemainingExamSeconds,
  loadExamAttemptSnapshot,
  resolveExamAnswerConflict,
  type QueuedExamAnswer,
  type SyncedExamAnswer,
} from '@/lib/exam-offline';
import type { ExamMeta, Question } from '@/types/cbt';

type ExamAnswerConflict = {
  entry: QueuedExamAnswer;
  serverQuestion: Question;
};

function findAnswerConflicts(
  questions: Question[],
  entries: QueuedExamAnswer[],
): ExamAnswerConflict[] {
  return entries.flatMap((entry) => {
    const serverQuestion = questions.find((question) => question.question_id === entry.questionId);
    if (!serverQuestion || (!entry.requiresReview && entry.expectedRevision === serverQuestion.revision)) {
      return [];
    }
    return [{ entry, serverQuestion }];
  });
}

function displayAnswer(answer: unknown): string {
  if (answer === null || answer === undefined) return 'Belum dijawab';
  return typeof answer === 'string' ? answer : JSON.stringify(answer, null, 2) ?? String(answer);
}

function getHttpStatus(error: unknown): number | undefined {
  if (typeof error !== 'object' || error === null || !('response' in error)) return undefined;
  const response = error.response;
  if (typeof response !== 'object' || response === null || !('status' in response)) return undefined;
  return typeof response.status === 'number' ? response.status : undefined;
}

function isAnswerFilled(val: any): boolean {
  if (val === undefined || val === null) return false;
  if (typeof val === 'string') return val.trim().length > 0;
  if (Array.isArray(val)) return val.length > 0;
  if (typeof val === 'object') {
    if ('value' in val) return Boolean(String(val.value || '').trim());
    if ('map' in val && val.map && typeof val.map === 'object') return Object.keys(val.map).length > 0;
    if ('pairs' in val && val.pairs && typeof val.pairs === 'object') return Object.keys(val.pairs).length > 0;
    if ('order' in val && Array.isArray(val.order)) return val.order.length > 0;
    if ('token_ids' in val && Array.isArray(val.token_ids)) return val.token_ids.length > 0;
    if ('marker_ids' in val && Array.isArray(val.marker_ids)) return val.marker_ids.length > 0;
    return Object.keys(val).length > 0;
  }
  return false;
}

function getNormalizedOptions(question: Question): Array<{ key: string; text: string }> {
  const payloadOpts = question.payload?.options;
  if (Array.isArray(payloadOpts) && payloadOpts.length > 0) {
    return payloadOpts.map((opt: any) => ({
      key: String(opt.key ?? opt.id ?? ''),
      text: String(opt.text ?? opt.label ?? ''),
    }));
  }
  if (question.options && typeof question.options === 'object') {
    return Object.entries(question.options).map(([key, value]) => ({
      key,
      text: String(value ?? ''),
    }));
  }
  return [];
}

function formatTime(seconds: number): string {
  const safe = Math.max(0, seconds);
  const h = Math.floor(safe / 3600);
  const m = Math.floor((safe % 3600) / 60);
  const s = safe % 60;
  return `${h.toString().padStart(2, '0')}:${m.toString().padStart(2, '0')}:${s.toString().padStart(2, '0')}`;
}

export default function ExamSessionPage({ params }: { params: Promise<{ attemptId: string }> }) {
  const { attemptId: attemptIdStr } = use(params);
  const router = useRouter();
  const attemptId = parseInt(attemptIdStr, 10);
  const userId = useAuthStore((state) => state.user?.id);

  const {
    questions,
    meta,
    currentQuestionIndex,
    setAttemptId,
    setQuestions,
    setMeta,
    setCurrentQuestionIndex,
    setAnswer,
    setQuestionRevision,
    toggleFlag,
    timeLeft,
    elapsedSeconds,
    setTimeLeft,
    decrementTime,
    incrementElapsed,
    reset,
  } = useExamStore();

  const [isLoading, setIsLoading] = useState(true);
  const [isOnline, setIsOnline] = useState(true);
  const [answerConflicts, setAnswerConflicts] = useState<ExamAnswerConflict[]>([]);
  const [isResolvingConflict, setIsResolvingConflict] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [submitDialogOpen, setSubmitDialogOpen] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [warningCount, setWarningCount] = useState(0);
  const [isPausedByProctor, setIsPausedByProctor] = useState(false);
  const [isSaving, setIsSaving] = useState(false);
  const [breakCountdown, setBreakCountdown] = useState<number | null>(null);
  const [pendingNextIndex, setPendingNextIndex] = useState<number | null>(null);
  const lastExtraTimeRef = useRef<number>(0);
  const submittedRef = useRef(false);

  useEffect(() => {
    const updateOnlineState = () => setIsOnline(navigator.onLine);
    updateOnlineState();
    window.addEventListener('online', updateOnlineState);
    window.addEventListener('offline', updateOnlineState);
    return () => {
      window.removeEventListener('online', updateOnlineState);
      window.removeEventListener('offline', updateOnlineState);
    };
  }, []);

  // Fetch questions online or restore the authorized attempt snapshot offline.
  useEffect(() => {
    let cancelled = false;
    const fetchQuestions = async () => {
      setIsLoading(true);
      setError(null);
      try {
        const res = await apiClient.cbt.getQuestions(attemptId);
        if (!res.success || !Array.isArray(res.data) || !res.meta) {
          throw new Error(res.message || 'Metadata attempt tidak tersedia.');
        }

        const examMeta: ExamMeta = res.meta;
        let currentQuestions = res.data;
        let currentConflicts: ExamAnswerConflict[] = [];
        if (userId) {
          try {
            await adoptLegacyExamAnswers(userId, attemptId, res.data);
            const queuedAnswers = await getQueuedExamAnswers(userId, attemptId);
            currentQuestions = applyQueuedExamAnswers(res.data, queuedAnswers);
            currentConflicts = findAnswerConflicts(res.data, queuedAnswers);
            await cacheExamAttemptSnapshot(userId, attemptId, res.data, examMeta);
          } catch (storageError) {
            alertActions.error(
              'Cadangan offline tidak tersedia',
              getErrorMessage(storageError, 'Soal dimuat, tetapi cache lokal gagal disimpan.'),
            );
          }
        }

        if (cancelled) return;
        setAttemptId(attemptId);
        setQuestions(currentQuestions);
        setAnswerConflicts(currentConflicts);
        setMeta(examMeta);
        setCurrentQuestionIndex(0);
        setIsPausedByProctor(Boolean(examMeta.paused_at || examMeta.proctor_status === 'paused'));
        lastExtraTimeRef.current = Number(examMeta.extra_time_seconds ?? 0);
        setTimeLeft(getRemainingExamSeconds({ meta: examMeta, cachedAt: Date.now() }));
      } catch (requestError) {
        if (cancelled) return;
        if (getHttpStatus(requestError) !== undefined || !userId) {
          setError(getErrorMessage(requestError, 'Terjadi kesalahan saat memuat soal'));
          return;
        }

        try {
          const snapshot = await loadExamAttemptSnapshot(userId, attemptId);
          if (!snapshot) {
            setError(getErrorMessage(requestError, 'Tidak ada cache attempt untuk melanjutkan offline.'));
            return;
          }
          const currentQuestions = applyQueuedExamAnswers(
            snapshot.questions,
            await getQueuedExamAnswers(userId, attemptId),
          );
          if (cancelled) return;
          setAttemptId(attemptId);
          setQuestions(currentQuestions);
          setAnswerConflicts([]);
          setMeta(snapshot.meta);
          setCurrentQuestionIndex(0);
          setIsPausedByProctor(Boolean(snapshot.meta.paused_at || snapshot.meta.proctor_status === 'paused'));
          lastExtraTimeRef.current = Number(snapshot.meta.extra_time_seconds ?? 0);
          setTimeLeft(getRemainingExamSeconds(snapshot));
        } catch (storageError) {
          setError(getErrorMessage(storageError, getErrorMessage(requestError, 'Gagal memulihkan attempt offline.')));
        }
      } finally {
        if (!cancelled) setIsLoading(false);
      }
    };

    void fetchQuestions();
    return () => {
      cancelled = true;
    };
  }, [attemptId, userId, setAttemptId, setQuestions, setMeta, setCurrentQuestionIndex, setTimeLeft]);

  const isNoLimit = meta?.timer_mode === 'no_limit';
  const security = meta?.security_checklist || {};

  // Timer tick (paused during proctor pause or section break)
  useEffect(() => {
    if (isLoading || error || isPausedByProctor || breakCountdown !== null || questions.length === 0) {
      return;
    }
    const timer = setInterval(() => {
      if (isNoLimit) incrementElapsed();
      else decrementTime();
    }, 1000);
    return () => clearInterval(timer);
  }, [isLoading, error, isPausedByProctor, breakCountdown, isNoLimit, questions.length, decrementTime, incrementElapsed]);

  // Section intermission break countdown
  useEffect(() => {
    if (breakCountdown === null) return;
    if (breakCountdown <= 0) {
      const target = pendingNextIndex;
      setBreakCountdown(null);
      setPendingNextIndex(null);
      if (target !== null) setCurrentQuestionIndex(target);
      return;
    }
    const t = setTimeout(() => setBreakCountdown((prev) => (prev !== null ? prev - 1 : null)), 1000);
    return () => clearTimeout(t);
  }, [breakCountdown, pendingNextIndex, setCurrentQuestionIndex]);

  // Proctoring: Heartbeat (sync extra time & proctor pause/force-submit) + Anti-cheat listeners
  useEffect(() => {
    if (!attemptId || isLoading || error) return;

    const heartbeatInterval = setInterval(() => {
      apiClient.cbt
        .heartbeat(attemptId)
        .then((res) => {
          const data = res?.data;
          if (!data) return;
          setIsPausedByProctor(Boolean(data.paused_at || data.proctor_status === 'paused'));
          if (data.proctor_status === 'completed' && !submittedRef.current) {
            submittedRef.current = true;
            alertActions.error('Ujian diakhiri pengawas', 'Sesi ujian telah diselesaikan oleh pengawas.');
            router.push(`/exams/result/${attemptId}`);
            return;
          }
          const serverExtra = Number(data.extra_time_seconds ?? 0);
          if (serverExtra > lastExtraTimeRef.current) {
            const delta = serverExtra - lastExtraTimeRef.current;
            lastExtraTimeRef.current = serverExtra;
            setTimeLeft(useExamStore.getState().timeLeft + delta);
            alertActions.success('Tambahan waktu diterima', `Pengawas menambahkan ${Math.round(delta / 60)} menit.`);
          }
        })
        .catch(() => {});
    }, 15000);

    const recordWarning = (eventType: string, message: string) => {
      if (security.block_tab_switch === false) return;
      apiClient.cbt
        .logEvent(attemptId, eventType, { timestamp: new Date().toISOString() })
        .then((res) => {
          if (res?.data?.tab_switch_count !== undefined) {
            setWarningCount(Number(res.data.tab_switch_count));
          } else {
            setWarningCount((c) => c + 1);
          }
        })
        .catch(() => setWarningCount((c) => c + 1));
      alertActions.error('Peringatan Anti-Cheat', message);
    };

    const handleVisibilityChange = () => {
      if (document.hidden) {
        recordWarning('visibility_hidden', 'Terdeteksi meninggalkan tab ujian.');
      } else {
        apiClient.cbt.logEvent(attemptId, 'visibility_visible', { timestamp: new Date().toISOString() }).catch(() => {});
      }
    };

    const handleBlur = () => {
      apiClient.cbt.logEvent(attemptId, 'window_blur', { timestamp: new Date().toISOString() }).catch(() => {});
    };

    const handleFocus = () => {
      apiClient.cbt.logEvent(attemptId, 'window_focus', { timestamp: new Date().toISOString() }).catch(() => {});
    };

    const handleFullscreenChange = () => {
      if (security.fullscreen_lock && !document.fullscreenElement) {
        recordWarning('fullscreen_exit', 'Anda keluar dari mode layar penuh (Full Screen). Harap kembali ke Full Screen.');
      }
    };

    const handleCopyPaste = (e: ClipboardEvent) => {
      if (!security.disable_copy_paste) return;
      e.preventDefault();
      recordWarning('copy_paste_blocked', 'Salin/tempel dinonaktifkan selama ujian berlangsung.');
    };

    let channel: BroadcastChannel | null = null;
    if (typeof window !== 'undefined' && 'BroadcastChannel' in window) {
      try {
        channel = new BroadcastChannel(`cbt_session_${attemptId}`);
        channel.postMessage({ type: 'NEW_TAB_OPENED', timestamp: Date.now() });
        channel.onmessage = (event) => {
          if (event.data?.type === 'NEW_TAB_OPENED') {
            recordWarning('multi_tab_detected', 'Terdeteksi membuka ujian di tab lain secara bersamaan.');
          }
        };
      } catch {
        // BroadcastChannel unsupported fallback
      }
    }

    document.addEventListener('visibilitychange', handleVisibilityChange);
    window.addEventListener('blur', handleBlur);
    window.addEventListener('focus', handleFocus);
    document.addEventListener('fullscreenchange', handleFullscreenChange);
    document.addEventListener('copy', handleCopyPaste);
    document.addEventListener('paste', handleCopyPaste);

    return () => {
      clearInterval(heartbeatInterval);
      document.removeEventListener('visibilitychange', handleVisibilityChange);
      window.removeEventListener('blur', handleBlur);
      window.removeEventListener('focus', handleFocus);
      document.removeEventListener('fullscreenchange', handleFullscreenChange);
      document.removeEventListener('copy', handleCopyPaste);
      document.removeEventListener('paste', handleCopyPaste);
      channel?.close();
    };
  }, [attemptId, isLoading, error, router, security.block_tab_switch, security.disable_copy_paste, security.fullscreen_lock, setTimeLeft]);

  const refreshAnswerConflicts = useCallback(async () => {
    if (!userId) throw new Error('Sesi pengguna tidak tersedia untuk menyelesaikan konflik.');
    const [response, entries] = await Promise.all([
      apiClient.cbt.getQuestions(attemptId),
      getQueuedExamAnswers(userId, attemptId),
    ]);
    if (!response.success || !Array.isArray(response.data)) {
      throw new Error(response.message || 'Versi jawaban server tidak dapat dimuat.');
    }

    const conflicts = findAnswerConflicts(response.data, entries);
    if (conflicts.length === 0) return false;
    setSubmitDialogOpen(false);
    setAnswerConflicts(conflicts);
    return true;
  }, [attemptId, userId]);

  const syncQueuedAnswers = useCallback(async () => {
    if (!userId || !navigator.onLine) return [];

    let synced: SyncedExamAnswer[];
    try {
      synced = await flushExamAnswers(userId, attemptId, async (entry) => {
        const change = {
          expectedRevision: entry.expectedRevision,
          idempotencyKey: entry.idempotencyKey,
          ...(Object.prototype.hasOwnProperty.call(entry, 'answer') ? { answer: entry.answer } : {}),
          ...(Object.prototype.hasOwnProperty.call(entry, 'flagged') ? { flagged: entry.flagged } : {}),
        };
        const response = await apiClient.cbt.saveAnswer(attemptId, entry.questionId, change);
        if (!response.success || !response.data) {
          throw new Error(response.message || 'Jawaban belum tersinkron.');
        }
        return { questionId: entry.questionId, revision: response.data.revision };
      });
    } catch (syncError) {
      if (
        syncError instanceof ExamAnswersNeedReviewError ||
        getHttpStatus(syncError) === 409
      ) {
        if (await refreshAnswerConflicts()) return null;
      }
      throw syncError;
    }

    synced.forEach(({ questionId, revision }) => setQuestionRevision(questionId, revision));
    return synced;
  }, [attemptId, refreshAnswerConflicts, setQuestionRevision, userId]);

  const resolveAnswerConflict = useCallback(async (
    conflict: ExamAnswerConflict,
    keepLocal: boolean,
  ) => {
    if (!userId || !navigator.onLine) return;

    setIsResolvingConflict(true);
    try {
      const response = await apiClient.cbt.getQuestions(attemptId);
      if (!response.success || !Array.isArray(response.data)) {
        throw new Error(response.message || 'Versi jawaban server tidak dapat dimuat.');
      }
      const serverQuestion = response.data.find(
        (question) => question.question_id === conflict.entry.questionId,
      );
      if (!serverQuestion) throw new Error('Soal konflik tidak ditemukan pada server.');

      await resolveExamAnswerConflict(
        userId,
        attemptId,
        conflict.entry.questionId,
        serverQuestion,
        keepLocal,
      );
      const queuedAnswers = await getQueuedExamAnswers(userId, attemptId);
      setQuestions(applyQueuedExamAnswers(
        useExamStore.getState().questions.map((question) =>
          question.question_id === serverQuestion.question_id ? serverQuestion : question,
        ),
        queuedAnswers,
      ));

      const remainingConflicts = answerConflicts.filter(
        (item) => item.entry.questionId !== conflict.entry.questionId,
      );
      setAnswerConflicts(remainingConflicts);
      if (remainingConflicts.length === 0) await syncQueuedAnswers();
    } catch (resolutionError) {
      alertActions.error(
        'Konflik jawaban belum terselesaikan',
        getErrorMessage(resolutionError, 'Periksa koneksi lalu pilih kembali versi jawaban.'),
      );
    } finally {
      setIsResolvingConflict(false);
    }
  }, [answerConflicts, attemptId, setQuestions, syncQueuedAnswers, userId]);

  useEffect(() => {
    if (!isOnline || !userId) return;
    void syncQueuedAnswers().catch((syncError) => {
      alertActions.error(
        'Sinkronisasi jawaban tertunda',
        getErrorMessage(syncError, 'Draft lokal tetap tersimpan dan akan dicoba kembali.'),
      );
    });
  }, [isOnline, syncQueuedAnswers, userId]);

  const executeSubmit = useCallback(async () => {
    if (submittedRef.current) return;
    if (!isOnline || !navigator.onLine) {
      alertActions.error('Koneksi internet dibutuhkan', 'Sambungkan internet untuk mengumpulkan ujian.');
      return;
    }
    if (!userId) {
      alertActions.error('Sesi pengguna tidak tersedia', 'Login kembali sebelum mengumpulkan ujian.');
      return;
    }

    submittedRef.current = true;
    setIsSubmitting(true);
    setSubmitDialogOpen(false);
    try {
      const syncResult = await syncQueuedAnswers();
      if (syncResult === null) {
        submittedRef.current = false;
        return;
      }
      if (await getPendingExamAnswerCount(userId, attemptId)) {
        throw new Error('Masih ada jawaban yang belum tersinkron. Selesaikan konflik sebelum mengumpulkan ujian.');
      }

      const res = await apiClient.cbt.submitExam(attemptId);
      if (res.success) {
        try {
          await clearExamAttempt(userId, attemptId);
        } catch (storageError) {
          alertActions.error(
            'Cache lokal belum terhapus',
            getErrorMessage(storageError, 'Ujian sudah terkirim, tetapi cache lokal gagal dihapus.'),
          );
        }
        reset();
        alertActions.success(
          'Ujian berhasil dikumpulkan',
          res.data?.is_irt_pending
            ? 'Jawaban tersimpan. Skor akhir menunggu kalibrasi IRT dan publikasi Admin.'
            : `Jawaban untuk attempt #${attemptId} berhasil dikirim.`
        );
        router.push(`/exams/result/${attemptId}`);
      } else {
        submittedRef.current = false;
        alertActions.error('Gagal mengumpulkan ujian', res.message || 'Jawaban ujian gagal dikirim.');
      }
    } catch (submitError) {
      submittedRef.current = false;
      alertActions.error(
        'Gagal mengumpulkan ujian',
        getErrorMessage(submitError, 'Terjadi kesalahan saat mengirim jawaban.')
      );
    } finally {
      setIsSubmitting(false);
    }
  }, [attemptId, isOnline, reset, router, syncQueuedAnswers, userId]);

  // Auto-submit when countdown hits zero
  useEffect(() => {
    if (isOnline && !isNoLimit && timeLeft === 0 && !isLoading && !error && questions.length > 0 && !submittedRef.current) {
      void executeSubmit();
    }
  }, [isOnline, isNoLimit, timeLeft, isLoading, error, questions.length, executeSubmit]);

  const handleAnswerChange = useCallback(
    async (answer: any) => {
      const currentQ = questions[currentQuestionIndex];
      if (!currentQ || (!isNoLimit && timeLeft === 0)) return;
      if (!userId) {
        alertActions.error('Sesi pengguna tidak tersedia', 'Login kembali sebelum menjawab.');
        return;
      }
      setAnswer(currentQ.id, answer);
      setIsSaving(true);
      let queued = false;
      try {
        await enqueueExamAnswer({
          userId,
          attemptId,
          questionId: currentQ.question_id,
          expectedRevision: currentQ.revision,
          answer,
        });
        queued = true;
        if (navigator.onLine) await syncQueuedAnswers();
      } catch (syncError) {
        alertActions.error(
          queued ? 'Jawaban belum tersinkron' : 'Jawaban belum tersimpan',
          getErrorMessage(
            syncError,
            queued
              ? 'Draft tetap tersimpan di perangkat dan akan dicoba kembali.'
              : 'Perangkat tidak dapat menyimpan draft lokal. Jangan tutup halaman.',
          ),
        );
      } finally {
        setIsSaving(false);
      }
    },
    [attemptId, currentQuestionIndex, isNoLimit, questions, setAnswer, syncQueuedAnswers, timeLeft, userId]
  );

  const handleToggleFlag = useCallback(async () => {
    const currentQ = questions[currentQuestionIndex];
    if (!currentQ || (!isNoLimit && timeLeft === 0)) return;
    if (!userId) {
      alertActions.error('Sesi pengguna tidak tersedia', 'Login kembali sebelum menandai soal.');
      return;
    }
    const nextFlagged = !currentQ.flagged;
    toggleFlag(currentQ.id);
    let queued = false;
    try {
      await enqueueExamAnswer({
        userId,
        attemptId,
        questionId: currentQ.question_id,
        expectedRevision: currentQ.revision,
        flagged: nextFlagged,
      });
      queued = true;
      if (navigator.onLine) await syncQueuedAnswers();
    } catch (syncError) {
      alertActions.error(
        queued ? 'Penanda belum tersinkron' : 'Penanda belum tersimpan',
        getErrorMessage(syncError, 'Perangkat tidak dapat menyimpan perubahan penanda.'),
      );
    }
  }, [attemptId, currentQuestionIndex, isNoLimit, questions, syncQueuedAnswers, timeLeft, toggleFlag, userId]);

  const navigateToIndex = (targetIdx: number) => {
    if (targetIdx < 0 || targetIdx >= questions.length) return;
    if (meta?.prevent_backtracking && targetIdx < currentQuestionIndex) return;
    const currQ = questions[currentQuestionIndex];
    const nextQ = questions[targetIdx];
    if (
      currQ &&
      nextQ &&
      targetIdx > currentQuestionIndex &&
      currQ.section_id !== nextQ.section_id &&
      currQ.transition_mode === 'intermission_break' &&
      Number(currQ.break_duration_seconds || 0) > 0
    ) {
      setPendingNextIndex(targetIdx);
      setBreakCountdown(Number(currQ.break_duration_seconds));
      return;
    }
    setCurrentQuestionIndex(targetIdx);
  };

  const enterFullscreen = () => {
    if (typeof document !== 'undefined' && document.documentElement.requestFullscreen) {
      document.documentElement.requestFullscreen().catch(() => {});
    }
  };

  const stats = useMemo(() => {
    const answered = questions.filter((q) => isAnswerFilled(q.user_answer)).length;
    const flagged = questions.filter((q) => q.flagged).length;
    return {
      total: questions.length,
      answered,
      unanswered: questions.length - answered,
      flagged,
    };
  }, [questions]);

  if (isLoading) {
    return <PageLoader message="Memuat soal ujian..." />;
  }

  if (error || questions.length === 0) {
    return (
      <div className="flex h-screen flex-col items-center justify-center px-4 text-center">
        <AlertTriangle className="mb-4 h-12 w-12 text-destructive" />
        <h1 className="text-xl font-bold text-destructive">Sesi Ujian Tidak Tersedia</h1>
        <p className="mb-4 mt-1 text-sm text-muted-foreground">{error || 'Belum ada soal pada paket ujian ini.'}</p>
        <Button onClick={() => router.push('/workspace')}>Kembali ke Workspace</Button>
      </div>
    );
  }

  const currentQuestion = questions[currentQuestionIndex];
  const hasContext = Boolean(currentQuestion?.context_body || currentQuestion?.context_media_url);
  const isSplitPane = meta?.visual_mode === 'utbk' && hasContext;
  const preventBack = Boolean(meta?.prevent_backtracking);

  // Render interactive input per 7 question types
  const renderQuestionInput = (q: Question) => {
    const qType = String(q.type || 'single_choice').toLowerCase();
    const opts = getNormalizedOptions(q);
    const payload = q.payload || {};
    const val = q.user_answer;

    // 1. Single Choice
    if (qType === 'single_choice' || qType === 'multiple_choice' || qType === 'mcq' || qType === 'single') {
      const selectedKey = typeof val === 'string' ? val : val?.key || '';
      return (
        <div className="space-y-3">
          {opts.map((opt) => {
            const active = selectedKey === opt.key;
            return (
              <button
                key={opt.key}
                type="button"
                onClick={() => void handleAnswerChange(opt.key)}
                className={cn(
                  'flex w-full items-start gap-3.5 rounded-xl border-2 p-4 text-left transition-colors',
                  active
                    ? 'border-primary bg-primary/5'
                    : 'border-border bg-card hover:border-foreground/30 hover:bg-muted/40'
                )}
              >
                <span
                  className={cn(
                    'mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full border-2 text-sm font-bold',
                    active
                      ? 'border-primary bg-primary text-primary-foreground'
                      : 'border-muted-foreground/50 text-muted-foreground'
                  )}
                >
                  {opt.key}
                </span>
                <div className="min-w-0 flex-1 text-sm leading-relaxed sm:text-base">
                  <SafeHtmlRenderer html={opt.text} format={q.stem_format || 'markdown'} />
                </div>
              </button>
            );
          })}
        </div>
      );
    }

    // 2. MCMA (Multiple Choice Multiple Answer)
    if (qType === 'mcma' || qType === 'multiple_choice_multiple') {
      const selected: string[] = Array.isArray(val) ? val : [];
      const toggle = (key: string) => {
        const next = selected.includes(key) ? selected.filter((k) => k !== key) : [...selected, key].sort();
        void handleAnswerChange(next);
      };
      return (
        <div className="space-y-2.5">
          <p className="text-xs font-medium text-muted-foreground">Pilih semua jawaban yang benar.</p>
          {opts.map((opt) => {
            const active = selected.includes(opt.key);
            return (
              <button
                key={opt.key}
                type="button"
                onClick={() => toggle(opt.key)}
                className={cn(
                  'flex w-full items-start gap-3.5 rounded-xl border-2 p-4 text-left transition-colors',
                  active ? 'border-primary bg-primary/5' : 'border-border bg-card hover:bg-muted/40'
                )}
              >
                <span
                  className={cn(
                    'mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-md border-2 text-xs font-bold',
                    active
                      ? 'border-primary bg-primary text-primary-foreground'
                      : 'border-muted-foreground/50 text-muted-foreground'
                  )}
                >
                  {active ? '✓' : opt.key}
                </span>
                <div className="min-w-0 flex-1 text-sm leading-relaxed">
                  <SafeHtmlRenderer html={opt.text} format={q.stem_format || 'markdown'} />
                </div>
              </button>
            );
          })}
        </div>
      );
    }

    // 3. True / False or Categorize
    if (qType === 'true_false') {
      if (payload.mode === 'categorize' && Array.isArray(payload.statements)) {
        const cats: string[] = Array.isArray(payload.categories) && payload.categories.length > 0
          ? payload.categories
          : ['Benar', 'Salah'];
        const currentMap: Record<string, string> = val?.map && typeof val.map === 'object' ? val.map : {};
        return (
          <div className="overflow-hidden rounded-xl border">
            <table className="w-full text-sm">
              <thead className="bg-muted/60">
                <tr>
                  <th className="p-3 text-left font-semibold">Pernyataan</th>
                  {cats.map((c) => (
                    <th key={c} className="w-24 p-3 text-center font-semibold">{c}</th>
                  ))}
                </tr>
              </thead>
              <tbody className="divide-y">
                {payload.statements.map((st: any) => (
                  <tr key={st.id}>
                    <td className="p-3">{st.text}</td>
                    {cats.map((c) => {
                      const picked = currentMap[st.id] === c;
                      return (
                        <td key={c} className="p-3 text-center">
                          <button
                            type="button"
                            onClick={() =>
                              void handleAnswerChange({
                                mode: 'categorize',
                                map: { ...currentMap, [st.id]: c },
                              })
                            }
                            className={cn(
                              'mx-auto flex size-7 items-center justify-center rounded-full border-2 text-xs font-bold transition-colors',
                              picked
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-muted-foreground/40 hover:border-foreground'
                            )}
                          >
                            {picked ? '●' : ''}
                          </button>
                        </td>
                      );
                    })}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        );
      }
      const picked = typeof val === 'string' ? val.toUpperCase() : String(val?.value || '').toUpperCase();
      return (
        <div className="grid grid-cols-2 gap-3">
          {[
            { key: 'TRUE', label: 'Benar' },
            { key: 'FALSE', label: 'Salah' },
          ].map((item) => (
            <button
              key={item.key}
              type="button"
              onClick={() => void handleAnswerChange(item.key)}
              className={cn(
                'rounded-xl border-2 p-4 text-center text-base font-semibold transition-colors',
                picked === item.key
                  ? 'border-primary bg-primary/5 text-primary'
                  : 'border-border bg-card hover:bg-muted/40'
              )}
            >
              {item.label}
            </button>
          ))}
        </div>
      );
    }

    // 4. Short Answer / Fill in the Blank
    if (qType === 'short_answer' || qType === 'fill_in_blank') {
      return (
        <div className="space-y-2">
          <p className="text-xs text-muted-foreground">Ketik jawaban singkat Anda pada kolom di bawah.</p>
          <Input
            value={typeof val === 'string' ? val : ''}
            onChange={(e) => void handleAnswerChange(e.target.value)}
            placeholder="Tulis jawaban di sini..."
            className="h-12 text-base"
          />
        </div>
      );
    }

    // 5. Matching / Reorder
    if (qType === 'matching') {
      if (payload.mode === 'reorder' && Array.isArray(payload.items)) {
        const order: string[] = Array.isArray(val?.order)
          ? val.order
          : payload.items.map((i: any) => i.id);
        const byId = new Map<string, any>(payload.items.map((i: any) => [i.id, i]));
        const move = (idx: number, dir: -1 | 1) => {
          const next = [...order];
          const swap = idx + dir;
          if (swap < 0 || swap >= next.length) return;
          [next[idx], next[swap]] = [next[swap], next[idx]];
          void handleAnswerChange({ order: next });
        };
        return (
          <div className="space-y-2">
            <p className="text-xs text-muted-foreground">Urutkan item dari atas ke bawah menggunakan tombol panah.</p>
            {order.map((id, idx) => (
              <div key={id} className="flex items-center justify-between gap-3 rounded-lg border bg-card p-3">
                <div className="flex items-center gap-3 text-sm">
                  <Badge variant="secondary" className="tabular-nums">{idx + 1}</Badge>
                  <span>{byId.get(id)?.text || id}</span>
                </div>
                <div className="flex gap-1">
                  <Button type="button" size="icon" variant="outline" className="size-7" disabled={idx === 0} onClick={() => move(idx, -1)}>
                    <ArrowUp className="size-3.5" />
                  </Button>
                  <Button type="button" size="icon" variant="outline" className="size-7" disabled={idx === order.length - 1} onClick={() => move(idx, 1)}>
                    <ArrowDown className="size-3.5" />
                  </Button>
                </div>
              </div>
            ))}
          </div>
        );
      }
      const left = Array.isArray(payload.left) ? payload.left : [];
      const right = Array.isArray(payload.right) ? payload.right : [];
      const pairs: Record<string, string> = val?.pairs && typeof val.pairs === 'object' ? val.pairs : {};
      return (
        <div className="space-y-3">
          {left.map((lItem: any) => (
            <div key={lItem.id} className="flex flex-col gap-2 rounded-lg border bg-card p-3 sm:flex-row sm:items-center sm:justify-between">
              <span className="text-sm font-medium">{lItem.text}</span>
              <select
                value={pairs[lItem.id] || ''}
                onChange={(e) =>
                  void handleAnswerChange({
                    pairs: { ...pairs, [lItem.id]: e.target.value },
                  })
                }
                className="h-9 rounded-md border border-input bg-background px-2.5 text-sm sm:w-56"
              >
                <option value="">-- Pilih pasangan --</option>
                {right.map((rItem: any) => (
                  <option key={rItem.id} value={rItem.id}>{rItem.text}</option>
                ))}
              </select>
            </div>
          ))}
        </div>
      );
    }

    // 6. Hotspot / Hot Text
    if (qType === 'hotspot') {
      if (payload.mode === 'hotspot' && payload.image_url) {
        const picked: string[] = Array.isArray(val?.marker_ids) ? val.marker_ids : [];
        const markers = Array.isArray(payload.markers) ? payload.markers : [];
        const toggleMarker = (id: string) => {
          const next = picked.includes(id) ? picked.filter((x) => x !== id) : [...picked, id];
          void handleAnswerChange({ marker_ids: next });
        };
        return (
          <div className="space-y-2">
            <p className="text-xs text-muted-foreground">Klik area titik yang sesuai pada gambar.</p>
            <div className="relative overflow-hidden rounded-xl border">
              <img src={payload.image_url} alt="Hotspot" className="w-full object-contain" />
              {markers.map((m: any) => {
                const active = picked.includes(m.id);
                return (
                  <button
                    key={m.id}
                    type="button"
                    onClick={() => toggleMarker(m.id)}
                    style={{ left: `${m.x}%`, top: `${m.y}%` }}
                    className={cn(
                      'absolute -translate-x-1/2 -translate-y-1/2 rounded-full border-2 px-2 py-0.5 text-[11px] font-bold shadow transition-transform hover:scale-105',
                      active
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'border-white bg-black/70 text-white'
                    )}
                  >
                    {m.label || m.id}
                  </button>
                );
              })}
            </div>
          </div>
        );
      }
      const tokens = Array.isArray(payload.text_tokens) ? payload.text_tokens : [];
      const picked: string[] = Array.isArray(val?.token_ids) ? val.token_ids : [];
      return (
        <div className="space-y-2">
          <p className="text-xs text-muted-foreground">Klik potongan teks yang benar.</p>
          <div className="flex flex-wrap gap-2">
            {tokens.map((tok: any) => {
              const active = picked.includes(tok.id);
              return (
                <button
                  key={tok.id}
                  type="button"
                  onClick={() => {
                    const next = active ? picked.filter((x) => x !== tok.id) : [...picked, tok.id];
                    void handleAnswerChange({ token_ids: next });
                  }}
                  className={cn(
                    'rounded-lg border px-3 py-2 text-sm transition-colors',
                    active ? 'border-primary bg-primary text-primary-foreground' : 'border-border bg-card hover:bg-muted'
                  )}
                >
                  {tok.text}
                </button>
              );
            })}
          </div>
        </div>
      );
    }

    // 7. Essay / Uraian
    const essayText = typeof val === 'string' ? val : '';
    const wordCount = essayText.trim() ? essayText.trim().split(/\s+/).length : 0;
    return (
      <div className="space-y-2">
        <Textarea
          rows={6}
          value={essayText}
          onChange={(e) => void handleAnswerChange(e.target.value)}
          placeholder="Tulis jawaban uraian Anda secara lengkap..."
          className="text-sm leading-relaxed"
        />
        <div className="flex items-center justify-between text-xs text-muted-foreground tabular-nums">
          <span>{wordCount} kata</span>
          {payload.min_words || payload.max_words ? (
            <span>
              Target: {payload.min_words ?? 0} – {payload.max_words ?? '∞'} kata
            </span>
          ) : null}
        </div>
      </div>
    );
  };

  // Dynamic context stimulus — NEVER renders title, body_content + media only
  const renderContextStimulus = () => {
    if (!hasContext) return null;
    return (
      <div className="space-y-3 rounded-xl border border-chart-2/30 bg-chart-2/5 p-4">
        {currentQuestion.context_media_url && (
          <div>
            {currentQuestion.context_media_type === 'audio' ? (
              <audio src={currentQuestion.context_media_url} controls className="w-full" />
            ) : currentQuestion.context_media_type === 'video' ? (
              <video src={currentQuestion.context_media_url} controls className="max-h-64 w-full rounded bg-black/80" />
            ) : (
              <img
                src={currentQuestion.context_media_url}
                alt="Stimulus soal"
                className="max-h-80 w-full rounded-lg border object-contain bg-background"
              />
            )}
          </div>
        )}
        {currentQuestion.context_body && (
          <div className="text-sm leading-relaxed text-foreground">
            <SafeHtmlRenderer
              html={currentQuestion.context_body}
              format={currentQuestion.context_format || 'markdown'}
            />
          </div>
        )}
      </div>
    );
  };

  return (
    <div
      className={cn(
        'flex h-screen overflow-hidden bg-background',
        security.disable_copy_paste && 'select-none'
      )}
    >
      {!isOnline ? (
        <div
          role="status"
          className="fixed inset-x-4 top-4 z-50 mx-auto flex max-w-2xl items-start gap-3 rounded-lg border border-amber-500/40 bg-background p-3 text-sm shadow-lg"
        >
          <AlertTriangle className="mt-0.5 size-4 shrink-0 text-amber-600" />
          <p>
            <strong>Mode offline.</strong> Jawaban disimpan di perangkat dan akan disinkronkan saat tersambung.
            Pengumpulan ujian memerlukan koneksi internet.
          </p>
        </div>
      ) : null}

      {/* Sidebar — Question Navigation */}
      <aside className="hidden w-64 shrink-0 flex-col border-r bg-muted/20 md:flex">
        <div className="border-b p-4">
          <h2 className="truncate text-sm font-bold">{meta?.package_name || 'Navigasi Soal'}</h2>
          <p className="mt-0.5 text-xs text-muted-foreground tabular-nums">
            {stats.answered}/{stats.total} terjawab
            {stats.flagged > 0 ? ` · ${stats.flagged} ragu` : ''}
          </p>
        </div>
        <div className="flex-1 overflow-y-auto p-4">
          <div className="grid grid-cols-5 gap-2">
            {questions.map((q, idx) => {
              const filled = isAnswerFilled(q.user_answer);
              const locked = preventBack && idx < currentQuestionIndex;
              return (
                <Button
                  key={q.id}
                  variant={currentQuestionIndex === idx ? 'default' : filled ? 'secondary' : 'outline'}
                  size="sm"
                  disabled={locked}
                  className={cn(
                    'relative h-10 w-10 p-0 tabular-nums',
                    q.flagged && 'border-2 border-amber-500'
                  )}
                  onClick={() => navigateToIndex(idx)}
                >
                  {idx + 1}
                  {q.flagged && (
                    <span className="absolute -right-1 -top-1 h-2.5 w-2.5 rounded-full bg-amber-500" />
                  )}
                </Button>
              );
            })}
          </div>
        </div>
        <div className="space-y-2 border-t p-4 text-xs text-muted-foreground">
          <div className="flex items-center gap-2"><span className="size-3 rounded-full bg-primary" /> Aktif</div>
          <div className="flex items-center gap-2"><span className="size-3 rounded-full bg-secondary border" /> Terjawab</div>
          <div className="flex items-center gap-2"><span className="size-3 rounded-full border border-input" /> Belum Dijawab</div>
          <div className="flex items-center gap-2"><span className="size-3 rounded-full border-2 border-amber-500" /> Ragu-ragu</div>
        </div>
      </aside>

      {/* Main Content */}
      <main className="flex min-w-0 flex-1 flex-col">
        {/* Top Header */}
        <header className="flex h-16 shrink-0 items-center justify-between gap-3 border-b bg-card px-4 sm:px-6">
          <div className="flex min-w-0 items-center gap-2">
            <span className="text-sm font-bold sm:text-base tabular-nums">
              Soal {currentQuestionIndex + 1}/{questions.length}
            </span>
            {currentQuestion?.section_title && (
              <Badge variant="outline" className="hidden truncate sm:inline-flex">
                <Layers className="mr-1 size-3" /> {currentQuestion.section_title}
              </Badge>
            )}
            {isSaving && <span className="hidden text-[11px] text-muted-foreground sm:inline">Menyimpan…</span>}
          </div>

          <div className="flex items-center gap-2 sm:gap-3">
            {warningCount > 0 && (
              <Badge variant="outline" className="border-destructive/40 bg-destructive/10 text-destructive tabular-nums">
                <ShieldAlert className="mr-1 size-3" /> {warningCount}
              </Badge>
            )}
            {security.fullscreen_lock && (
              <Button variant="ghost" size="icon" onClick={enterFullscreen} title="Mode Fullscreen">
                <Maximize2 className="size-4" />
              </Button>
            )}
            <div
              className={cn(
                'flex items-center rounded-md bg-muted px-3 py-1.5 font-mono text-sm font-bold tabular-nums sm:text-base',
                !isNoLimit && timeLeft < 300 && 'bg-destructive/10 text-destructive'
              )}
            >
              <Clock className="mr-1.5 size-4" />
              {isNoLimit ? formatTime(elapsedSeconds) : formatTime(timeLeft)}
            </div>
            <Button variant="destructive" size="sm" onClick={() => setSubmitDialogOpen(true)} disabled={isSubmitting}>
              {isSubmitting ? <Spinner size="sm" variant="white" className="mr-1.5" /> : <Send className="mr-1.5 size-3.5" />}
              <span className="hidden sm:inline">Selesai</span>
            </Button>
          </div>
        </header>

        {/* Proctor Pause Overlay */}
        {isPausedByProctor && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-background/90 backdrop-blur-sm p-6">
            <Card className="max-w-md text-center">
              <CardHeader>
                <PauseCircle className="mx-auto size-12 text-amber-500" />
                <h2 className="mt-2 text-xl font-bold">Ujian Dijeda oleh Pengawas</h2>
              </CardHeader>
              <CardContent className="text-sm text-muted-foreground">
                Timer ujian Anda dihentikan sementara. Mohon tunggu hingga pengawas melanjutkan sesi.
              </CardContent>
            </Card>
          </div>
        )}

        {/* Intermission Break Overlay */}
        {breakCountdown !== null && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-background/90 backdrop-blur-sm p-6">
            <Card className="max-w-md text-center">
              <CardHeader>
                <Coffee className="mx-auto size-12 text-chart-2" />
                <h2 className="mt-2 text-xl font-bold">Jeda Antar Sub-Tes</h2>
              </CardHeader>
              <CardContent className="space-y-4">
                <p className="text-sm text-muted-foreground">
                  Istirahat singkat sebelum melanjutkan ke sub-tes berikutnya.
                </p>
                <div className="font-mono text-4xl font-bold tabular-nums">{formatTime(breakCountdown)}</div>
              </CardContent>
              <CardFooter className="justify-center">
                <Button
                  onClick={() => {
                    const target = pendingNextIndex;
                    setBreakCountdown(null);
                    setPendingNextIndex(null);
                    if (target !== null) setCurrentQuestionIndex(target);
                  }}
                >
                  Lanjutkan Sekarang
                </Button>
              </CardFooter>
            </Card>
          </div>
        )}

        {/* Question Workspace */}
        <div className="flex-1 overflow-auto p-4 sm:p-6">
          <div className={cn('mx-auto h-full', isSplitPane ? 'max-w-6xl' : 'max-w-4xl')}>
            <Card className="flex min-h-full flex-col">
              <CardHeader className="flex flex-row items-start justify-between gap-3 border-b pb-4">
                <div className="flex flex-wrap items-center gap-2">
                  <Badge variant="secondary" className="uppercase text-[10px]">
                    {String(currentQuestion.type || 'single_choice').replace(/_/g, ' ')}
                  </Badge>
                  {preventBack && (
                    <Badge variant="outline" className="text-[10px] border-rose-500/30 text-rose-600">
                      <Lock className="mr-1 size-3" /> Mode Satu Arah
                    </Badge>
                  )}
                </div>
                <Button
                  type="button"
                  variant={currentQuestion.flagged ? 'secondary' : 'ghost'}
                  size="sm"
                  className={cn(currentQuestion.flagged && 'border border-amber-500 text-amber-600 dark:text-amber-400')}
                  onClick={() => void handleToggleFlag()}
                >
                  <Flag className="mr-1.5 size-4" />
                  {currentQuestion.flagged ? 'Ditandai Ragu' : 'Tandai Ragu'}
                </Button>
              </CardHeader>

              <CardContent className="flex-1 p-5 sm:p-6">
                {isSplitPane ? (
                  <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <div className="lg:sticky lg:top-0 lg:self-start">{renderContextStimulus()}</div>
                    <div className="space-y-5">
                      <div className="text-base leading-relaxed">
                        <SafeHtmlRenderer
                          html={currentQuestion.stem}
                          format={currentQuestion.stem_format || 'markdown'}
                        />
                      </div>
                      {renderQuestionInput(currentQuestion)}
                    </div>
                  </div>
                ) : (
                  <div className="space-y-5">
                    {renderContextStimulus()}
                    <div className="text-base leading-relaxed sm:text-lg">
                      <SafeHtmlRenderer
                        html={currentQuestion.stem}
                        format={currentQuestion.stem_format || 'markdown'}
                      />
                    </div>
                    {renderQuestionInput(currentQuestion)}
                  </div>
                )}
              </CardContent>

              <CardFooter className="flex items-center justify-between gap-3 border-t p-4 sm:p-6">
                <Button
                  variant="outline"
                  onClick={() => navigateToIndex(currentQuestionIndex - 1)}
                  disabled={currentQuestionIndex === 0 || preventBack}
                >
                  <ChevronLeft className="mr-1.5 size-4" /> Sebelumnya
                </Button>
                <span className="text-xs text-muted-foreground tabular-nums">
                  {stats.answered}/{stats.total} terjawab
                </span>
                {currentQuestionIndex < questions.length - 1 ? (
                  <Button onClick={() => navigateToIndex(currentQuestionIndex + 1)}>
                    Selanjutnya <ChevronRight className="ml-1.5 size-4" />
                  </Button>
                ) : (
                  <Button onClick={() => setSubmitDialogOpen(true)} variant="destructive">
                    <CheckCircle2 className="mr-1.5 size-4" /> Kumpulkan Ujian
                  </Button>
                )}
              </CardFooter>
            </Card>
          </div>
        </div>
      </main>

      <Dialog open={answerConflicts.length > 0} onOpenChange={() => {}}>
        <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
          <DialogHeader>
            <DialogTitle>Periksa Konflik Jawaban</DialogTitle>
            <DialogDescription>
              Jawaban lokal berbeda dari versi server atau berasal dari antrean lama. Pilih versi untuk setiap soal;
              jawaban lokal tidak akan dikirim sebelum Anda menyetujuinya.
            </DialogDescription>
          </DialogHeader>
          <div className="space-y-4">
            {answerConflicts.map((conflict) => {
              const questionNumber = questions.findIndex(
                (question) => question.question_id === conflict.entry.questionId,
              ) + 1;
              const localHasAnswer = Object.prototype.hasOwnProperty.call(conflict.entry, 'answer');
              const localHasFlag = Object.prototype.hasOwnProperty.call(conflict.entry, 'flagged');
              return (
                <section key={conflict.entry.questionId} className="space-y-3 rounded-lg border p-4">
                  <div>
                    <h3 className="font-semibold">Soal {questionNumber || conflict.entry.questionId}</h3>
                    <p className="text-sm text-muted-foreground">
                      {conflict.entry.requiresReview
                        ? 'Draft versi lama belum memiliki revision yang dapat diverifikasi.'
                        : 'Jawaban soal ini berubah di server sejak draft lokal dibuat.'}
                    </p>
                  </div>
                  <div className="grid gap-3 md:grid-cols-2">
                    <div className="min-w-0 rounded-md bg-muted/60 p-3">
                      <h4 className="mb-2 text-sm font-semibold">Versi lokal</h4>
                      <pre className="max-h-36 overflow-auto whitespace-pre-wrap break-words text-sm">
                        {localHasAnswer ? displayAnswer(conflict.entry.answer) : 'Jawaban tidak diubah'}
                      </pre>
                      <p className="mt-2 text-xs text-muted-foreground">
                        Penanda ragu: {localHasFlag ? (conflict.entry.flagged ? 'Ya' : 'Tidak') : 'tidak diubah'}
                      </p>
                    </div>
                    <div className="min-w-0 rounded-md border p-3">
                      <h4 className="mb-2 text-sm font-semibold">Versi server</h4>
                      <pre className="max-h-36 overflow-auto whitespace-pre-wrap break-words text-sm">
                        {displayAnswer(conflict.serverQuestion.user_answer)}
                      </pre>
                      <p className="mt-2 text-xs text-muted-foreground">
                        Penanda ragu: {conflict.serverQuestion.flagged ? 'Ya' : 'Tidak'}
                      </p>
                    </div>
                  </div>
                  <div className="flex flex-col gap-2 sm:flex-row sm:justify-end">
                    <Button
                      type="button"
                      variant="outline"
                      disabled={!isOnline || isResolvingConflict}
                      onClick={() => void resolveAnswerConflict(conflict, false)}
                    >
                      Gunakan versi server
                    </Button>
                    <Button
                      type="button"
                      disabled={!isOnline || isResolvingConflict}
                      onClick={() => void resolveAnswerConflict(conflict, true)}
                    >
                      Pertahankan versi lokal
                    </Button>
                  </div>
                </section>
              );
            })}
          </div>
        </DialogContent>
      </Dialog>

      {/* Submit Confirmation Dialog (no window.confirm) */}
      <Dialog open={submitDialogOpen} onOpenChange={setSubmitDialogOpen}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>Kumpulkan Ujian?</DialogTitle>
            <DialogDescription>
              Pastikan semua jawaban sudah diperiksa. Pengumpulan memerlukan internet dan jawaban yang tersinkron.
            </DialogDescription>
          </DialogHeader>
          <div className="grid grid-cols-3 gap-2 py-2 text-center">
            <div className="rounded-lg border bg-emerald-500/10 p-3">
              <div className="text-xl font-bold text-emerald-700 dark:text-emerald-400 tabular-nums">{stats.answered}</div>
              <div className="text-[11px] text-muted-foreground">Terjawab</div>
            </div>
            <div className="rounded-lg border bg-muted p-3">
              <div className="text-xl font-bold tabular-nums">{stats.unanswered}</div>
              <div className="text-[11px] text-muted-foreground">Kosong</div>
            </div>
            <div className="rounded-lg border bg-amber-500/10 p-3">
              <div className="text-xl font-bold text-amber-700 dark:text-amber-400 tabular-nums">{stats.flagged}</div>
              <div className="text-[11px] text-muted-foreground">Ragu-ragu</div>
            </div>
          </div>
          <DialogFooter className="gap-2 sm:gap-0">
            <Button variant="outline" onClick={() => setSubmitDialogOpen(false)} disabled={isSubmitting}>
              Batal
            </Button>
            <Button
              variant="destructive"
              onClick={() => void executeSubmit()}
              disabled={isSubmitting || !isOnline}
            >
              {isSubmitting ? <Spinner size="sm" variant="white" className="mr-1.5" /> : null}
              {isOnline ? 'Ya, Kumpulkan Sekarang' : 'Menunggu koneksi'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
