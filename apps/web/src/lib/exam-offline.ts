import type { ExamMeta, Question } from '@/types/cbt';

const DB_NAME = 'ams-cbt-offline';
const DB_VERSION = 2;
const ANSWER_STORE = 'answerQueue';
const SNAPSHOT_STORE = 'attemptSnapshots';
const OWNER_ATTEMPT_INDEX = 'ownerAttempt';

export type QueuedExamAnswer = {
  key: string;
  ownerAttempt: string;
  userId: number;
  attemptId: number;
  questionId: number;
  answer?: unknown;
  flagged?: boolean;
  expectedRevision: number;
  idempotencyKey: string;
  requiresReview?: boolean;
  updatedAt: number;
};

export type ExamAttemptSnapshot = {
  key: string;
  userId: number;
  attemptId: number;
  questions: Question[];
  meta: ExamMeta;
  cachedAt: number;
};

export type SyncedExamAnswer = {
  questionId: number;
  revision: number;
};

type ExamAnswerChange = {
  userId: number;
  attemptId: number;
  questionId: number;
  expectedRevision: number;
  answer?: unknown;
  flagged?: boolean;
};

const activeFlushes = new Map<string, Promise<SyncedExamAnswer[]>>();

export class ExamAnswersNeedReviewError extends Error {
  constructor() {
    super('Local exam answers need review before synchronization');
    this.name = 'ExamAnswersNeedReviewError';
  }
}

function openDB(): Promise<IDBDatabase> {
  return new Promise((resolve, reject) => {
    if (typeof indexedDB === 'undefined') {
      reject(new Error('IndexedDB is unavailable'));
      return;
    }

    const request = indexedDB.open(DB_NAME, DB_VERSION);
    request.onupgradeneeded = () => {
      const db = request.result;
      const tx = request.transaction;
      if (!db.objectStoreNames.contains(ANSWER_STORE)) {
        const store = db.createObjectStore(ANSWER_STORE, { keyPath: 'key' });
        store.createIndex('attemptId', 'attemptId', { unique: false });
        store.createIndex('updatedAt', 'updatedAt', { unique: false });
      } else if (tx) {
        const store = tx.objectStore(ANSWER_STORE);
        if (!store.indexNames.contains('attemptId')) {
          store.createIndex('attemptId', 'attemptId', { unique: false });
        }
        if (!store.indexNames.contains('updatedAt')) {
          store.createIndex('updatedAt', 'updatedAt', { unique: false });
        }
      }

      const answerStore = tx?.objectStore(ANSWER_STORE);
      if (answerStore && !answerStore.indexNames.contains(OWNER_ATTEMPT_INDEX)) {
        answerStore.createIndex(OWNER_ATTEMPT_INDEX, OWNER_ATTEMPT_INDEX, { unique: false });
      }

      if (!db.objectStoreNames.contains(SNAPSHOT_STORE)) {
        db.createObjectStore(SNAPSHOT_STORE, { keyPath: 'key' });
      }
    };
    request.onsuccess = () => {
      request.result.onversionchange = () => request.result.close();
      resolve(request.result);
    };
    request.onerror = () => reject(request.error ?? new Error('Unable to open IndexedDB'));
    request.onblocked = () => reject(new Error('IndexedDB upgrade is blocked by another tab'));
  });
}

function transactionDone(tx: IDBTransaction): Promise<void> {
  return new Promise((resolve, reject) => {
    tx.oncomplete = () => resolve();
    tx.onabort = () => reject(tx.error ?? new Error('IndexedDB transaction aborted'));
    tx.onerror = () => reject(tx.error ?? new Error('IndexedDB transaction failed'));
  });
}

function requestResult<T>(request: IDBRequest<T>): Promise<T> {
  return new Promise((resolve, reject) => {
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error ?? new Error('IndexedDB request failed'));
  });
}

function ownerAttemptKey(userId: number, attemptId: number): string {
  return `${userId}:${attemptId}`;
}

function answerKey(userId: number, attemptId: number, questionId: number): string {
  return `${userId}:${attemptId}:${questionId}`;
}

export async function cacheExamAttemptSnapshot(
  userId: number,
  attemptId: number,
  questions: Question[],
  meta: ExamMeta,
): Promise<ExamAttemptSnapshot> {
  const snapshot: ExamAttemptSnapshot = {
    key: ownerAttemptKey(userId, attemptId),
    userId,
    attemptId,
    questions,
    meta,
    cachedAt: Date.now(),
  };
  const db = await openDB();
  try {
    const tx = db.transaction(SNAPSHOT_STORE, 'readwrite');
    tx.objectStore(SNAPSHOT_STORE).put(snapshot);
    await transactionDone(tx);
    return snapshot;
  } finally {
    db.close();
  }
}

export async function loadExamAttemptSnapshot(
  userId: number,
  attemptId: number,
): Promise<ExamAttemptSnapshot | null> {
  const db = await openDB();
  try {
    const tx = db.transaction(SNAPSHOT_STORE, 'readonly');
    const snapshot = await requestResult<ExamAttemptSnapshot | undefined>(
      tx.objectStore(SNAPSHOT_STORE).get(ownerAttemptKey(userId, attemptId)),
    );
    return snapshot ?? null;
  } finally {
    db.close();
  }
}

export async function adoptLegacyExamAnswers(
  userId: number,
  attemptId: number,
  questions: Question[],
): Promise<void> {
  const db = await openDB();
  try {
    const tx = db.transaction(ANSWER_STORE, 'readwrite');
    const store = tx.objectStore(ANSWER_STORE);
    const legacyRequest = store.index('attemptId').getAll(attemptId);
    legacyRequest.onsuccess = () => {
      for (const legacy of legacyRequest.result as Array<Partial<QueuedExamAnswer> & { key: string }>) {
        if (legacy.userId !== undefined) continue;
        const question = questions.find((item) => item.question_id === legacy.questionId);
        if (!question) continue;

        const key = answerKey(userId, attemptId, question.question_id);
        const existingRequest = store.get(key);
        existingRequest.onsuccess = () => {
          const existing = existingRequest.result as QueuedExamAnswer | undefined;
          if (!existing || (legacy.updatedAt ?? 0) > existing.updatedAt) {
            store.put({
              ...legacy,
              key,
              ownerAttempt: ownerAttemptKey(userId, attemptId),
              userId,
              attemptId,
              questionId: question.question_id,
              expectedRevision: question.revision,
              idempotencyKey: crypto.randomUUID(),
              requiresReview: true,
              updatedAt: legacy.updatedAt ?? Date.now(),
            } satisfies QueuedExamAnswer);
          }
          store.delete(legacy.key);
        };
      }
    };
    await transactionDone(tx);
  } finally {
    db.close();
  }
}

export async function getQueuedExamAnswers(
  userId: number,
  attemptId: number,
): Promise<QueuedExamAnswer[]> {
  const db = await openDB();
  try {
    const tx = db.transaction(ANSWER_STORE, 'readonly');
    const index = tx.objectStore(ANSWER_STORE).index(OWNER_ATTEMPT_INDEX);
    const entries = await requestResult<QueuedExamAnswer[]>(
      index.getAll(ownerAttemptKey(userId, attemptId)),
    );
    return entries.sort((a, b) => a.updatedAt - b.updatedAt);
  } finally {
    db.close();
  }
}

export function applyQueuedExamAnswers(
  questions: Question[],
  entries: QueuedExamAnswer[],
): Question[] {
  const latest = new Map<number, QueuedExamAnswer>();
  for (const entry of entries) latest.set(entry.questionId, entry);

  return questions.map((question) => {
    const pending = latest.get(question.question_id);
    if (!pending) return question;

    const restored = { ...question };
    if (Object.prototype.hasOwnProperty.call(pending, 'answer')) {
      restored.user_answer = pending.answer;
    }
    if (Object.prototype.hasOwnProperty.call(pending, 'flagged')) {
      restored.flagged = Boolean(pending.flagged);
    }
    return restored;
  });
}

export async function enqueueExamAnswer(change: ExamAnswerChange): Promise<QueuedExamAnswer> {
  const db = await openDB();
  try {
    const key = answerKey(change.userId, change.attemptId, change.questionId);
    const ownerAttempt = ownerAttemptKey(change.userId, change.attemptId);
    let queued: QueuedExamAnswer | undefined;
    const tx = db.transaction(ANSWER_STORE, 'readwrite');
    const store = tx.objectStore(ANSWER_STORE);
    const existingRequest = store.get(key);
    existingRequest.onsuccess = () => {
      const existing = existingRequest.result as QueuedExamAnswer | undefined;
      queued = {
        ...existing,
        ...change,
        key,
        ownerAttempt,
        expectedRevision: existing?.expectedRevision ?? change.expectedRevision,
        idempotencyKey: crypto.randomUUID(),
        updatedAt: Date.now(),
      };
      if (!Object.prototype.hasOwnProperty.call(change, 'answer') && existing && 'answer' in existing) {
        queued.answer = existing.answer;
      }
      if (!Object.prototype.hasOwnProperty.call(change, 'flagged') && existing && 'flagged' in existing) {
        queued.flagged = existing.flagged;
      }
      store.put(queued);
    };
    await transactionDone(tx);
    if (!queued) throw new Error('Answer was not saved to IndexedDB');
    return queued;
  } finally {
    db.close();
  }
}

async function updateAfterSync(
  db: IDBDatabase,
  entry: QueuedExamAnswer,
  revision: number,
): Promise<void> {
  const tx = db.transaction([ANSWER_STORE, SNAPSHOT_STORE], 'readwrite');
  const queueStore = tx.objectStore(ANSWER_STORE);
  const currentRequest = queueStore.get(entry.key);
  currentRequest.onsuccess = () => {
    const current = currentRequest.result as QueuedExamAnswer | undefined;
    if (current?.idempotencyKey === entry.idempotencyKey) {
      queueStore.delete(entry.key);
    } else if (current?.expectedRevision === entry.expectedRevision) {
      queueStore.put({ ...current, expectedRevision: revision });
    }
  };

  const snapshotStore = tx.objectStore(SNAPSHOT_STORE);
  const snapshotRequest = snapshotStore.get(ownerAttemptKey(entry.userId, entry.attemptId));
  snapshotRequest.onsuccess = () => {
    const snapshot = snapshotRequest.result as ExamAttemptSnapshot | undefined;
    if (!snapshot) return;

    snapshot.questions = snapshot.questions.map((question) => {
      if (question.question_id !== entry.questionId) return question;
      const updated = { ...question, revision };
      if (Object.prototype.hasOwnProperty.call(entry, 'answer')) {
        updated.user_answer = entry.answer;
      }
      if (Object.prototype.hasOwnProperty.call(entry, 'flagged')) {
        updated.flagged = Boolean(entry.flagged);
      }
      return updated;
    });
    snapshotStore.put(snapshot);
  };
  await transactionDone(tx);
}

async function flushQueue(
  userId: number,
  attemptId: number,
  saveAnswer: (entry: QueuedExamAnswer) => Promise<SyncedExamAnswer>,
): Promise<SyncedExamAnswer[]> {
  const db = await openDB();
  const synced: SyncedExamAnswer[] = [];
  try {
    while (true) {
      const tx = db.transaction(ANSWER_STORE, 'readonly');
      const entries = await requestResult<QueuedExamAnswer[]>(
        tx.objectStore(ANSWER_STORE)
          .index(OWNER_ATTEMPT_INDEX)
          .getAll(ownerAttemptKey(userId, attemptId)),
      );
      const entry = entries.sort((a, b) => a.updatedAt - b.updatedAt)[0];
      if (!entry) return synced;
      if (entry.requiresReview) throw new ExamAnswersNeedReviewError();

      const result = await saveAnswer(entry);
      if (!Number.isInteger(result.revision)) {
        throw new Error('Server did not return a valid answer revision');
      }
      await updateAfterSync(db, entry, result.revision);
      synced.push({ questionId: entry.questionId, revision: result.revision });
    }
  } finally {
    db.close();
  }
}

export function flushExamAnswers(
  userId: number,
  attemptId: number,
  saveAnswer: (entry: QueuedExamAnswer) => Promise<SyncedExamAnswer>,
): Promise<SyncedExamAnswer[]> {
  const key = ownerAttemptKey(userId, attemptId);
  const active = activeFlushes.get(key);
  if (active) return active;

  const operation = flushQueue(userId, attemptId, saveAnswer);
  activeFlushes.set(key, operation);
  return operation.finally(() => {
    if (activeFlushes.get(key) === operation) activeFlushes.delete(key);
  });
}

export async function getPendingExamAnswerCount(userId: number, attemptId: number): Promise<number> {
  return (await getQueuedExamAnswers(userId, attemptId)).length;
}

export async function clearExamAttempt(userId: number, attemptId: number): Promise<void> {
  const db = await openDB();
  try {
    const tx = db.transaction([ANSWER_STORE, SNAPSHOT_STORE], 'readwrite');
    const store = tx.objectStore(ANSWER_STORE);
    const ownerEntries = store.index(OWNER_ATTEMPT_INDEX).getAllKeys(ownerAttemptKey(userId, attemptId));
    ownerEntries.onsuccess = () => ownerEntries.result.forEach((key) => store.delete(key));

    const attemptEntries = store.index('attemptId').getAll(attemptId);
    attemptEntries.onsuccess = () => {
      for (const entry of attemptEntries.result as Array<Partial<QueuedExamAnswer> & { key: string }>) {
        if (entry.userId === userId || entry.userId === undefined) store.delete(entry.key);
      }
    };

    tx.objectStore(SNAPSHOT_STORE).delete(ownerAttemptKey(userId, attemptId));
    await transactionDone(tx);
  } finally {
    db.close();
  }
}

export async function resolveExamAnswerConflict(
  userId: number,
  attemptId: number,
  questionId: number,
  serverQuestion: Question,
  keepLocal: boolean,
): Promise<void> {
  if (!Number.isInteger(serverQuestion.revision)) {
    throw new Error('Server did not return a valid answer revision');
  }

  const db = await openDB();
  try {
    const tx = db.transaction([ANSWER_STORE, SNAPSHOT_STORE], 'readwrite');
    const answerStore = tx.objectStore(ANSWER_STORE);
    const key = answerKey(userId, attemptId, questionId);
    const answerRequest = answerStore.get(key);
    answerRequest.onsuccess = () => {
      const current = answerRequest.result as QueuedExamAnswer | undefined;
      if (!current) return;

      if (keepLocal) {
        answerStore.put({
          ...current,
          expectedRevision: serverQuestion.revision,
          idempotencyKey: crypto.randomUUID(),
          requiresReview: false,
        } satisfies QueuedExamAnswer);
      } else {
        answerStore.delete(key);
      }
    };

    const snapshotStore = tx.objectStore(SNAPSHOT_STORE);
    const snapshotKey = ownerAttemptKey(userId, attemptId);
    const snapshotRequest = snapshotStore.get(snapshotKey);
    snapshotRequest.onsuccess = () => {
      const snapshot = snapshotRequest.result as ExamAttemptSnapshot | undefined;
      if (!snapshot) return;
      snapshot.questions = snapshot.questions.map((question) =>
        question.question_id === questionId ? serverQuestion : question,
      );
      snapshotStore.put(snapshot);
    };
    await transactionDone(tx);
  } finally {
    db.close();
  }
}

export async function clearUserExamData(userId: number): Promise<void> {
  if (typeof indexedDB === 'undefined') return;

  const db = await openDB();
  try {
    const tx = db.transaction([ANSWER_STORE, SNAPSHOT_STORE], 'readwrite');
    const answerStore = tx.objectStore(ANSWER_STORE);
    const answersRequest = answerStore.getAll();
    answersRequest.onsuccess = () => {
      for (const entry of answersRequest.result as QueuedExamAnswer[]) {
        if (entry.userId === userId) answerStore.delete(entry.key);
      }
    };

    const snapshotStore = tx.objectStore(SNAPSHOT_STORE);
    const snapshotsRequest = snapshotStore.getAll();
    snapshotsRequest.onsuccess = () => {
      for (const snapshot of snapshotsRequest.result as ExamAttemptSnapshot[]) {
        if (snapshot.userId === userId) snapshotStore.delete(snapshot.key);
      }
    };
    await transactionDone(tx);
  } finally {
    db.close();
  }
}

export function getRemainingExamSeconds(
  snapshot: Pick<ExamAttemptSnapshot, 'meta' | 'cachedAt'>,
  now = Date.now(),
): number {
  const expiry = Date.parse(snapshot.meta.expires_at);
  const serverNow = Date.parse(snapshot.meta.server_now);
  if (!Number.isFinite(expiry) || !Number.isFinite(serverNow)) {
    throw new Error('Attempt deadline metadata is invalid');
  }

  const elapsed = Math.max(0, now - snapshot.cachedAt);
  return Math.max(0, Math.ceil((expiry - serverNow - elapsed) / 1000));
}
