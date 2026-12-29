const DB_NAME = 'ams-cbt-offline';
const DB_VERSION = 1;
const STORE_NAME = 'answerQueue';

function openDB(): Promise<IDBDatabase> {
  return new Promise((resolve, reject) => {
    if (!('indexedDB' in window)) {
      reject(new Error('IndexedDB is unavailable'));
      return;
    }

    const request = indexedDB.open(DB_NAME, DB_VERSION);
    request.onupgradeneeded = () => {
      const db = request.result;
      if (!db.objectStoreNames.contains(STORE_NAME)) {
        const store = db.createObjectStore(STORE_NAME, { keyPath: 'key' });
        store.createIndex('attemptId', 'attemptId', { unique: false });
        store.createIndex('updatedAt', 'updatedAt', { unique: false });
      }
    };
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
  });
}

export type QueuedExamAnswer = {
  key: string;
  attemptId: number;
  questionId: number;
  answer?: unknown;
  flagged?: boolean;
  updatedAt: number;
};

export async function enqueueExamAnswer(payload: Omit<QueuedExamAnswer, 'key' | 'updatedAt'>): Promise<void> {
  const db = await openDB();
  const entry: QueuedExamAnswer = {
    ...payload,
    key: `${payload.attemptId}:${payload.questionId}`,
    updatedAt: Date.now(),
  };

  await new Promise<void>((resolve, reject) => {
    const tx = db.transaction(STORE_NAME, 'readwrite');
    tx.objectStore(STORE_NAME).put(entry);
    tx.oncomplete = () => resolve();
    tx.onerror = () => reject(tx.error);
  });
  db.close();
}

export async function flushExamAnswers(
  attemptId: number,
  saveAnswer: (attemptId: number, questionId: number, answer?: unknown, flagged?: boolean) => Promise<unknown>,
): Promise<number> {
  const db = await openDB();
  const entries = await new Promise<QueuedExamAnswer[]>((resolve, reject) => {
    const tx = db.transaction(STORE_NAME, 'readonly');
    const index = tx.objectStore(STORE_NAME).index('attemptId');
    const request = index.getAll(attemptId);
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
  });

  let synced = 0;
  for (const entry of entries.sort((a, b) => a.updatedAt - b.updatedAt)) {
    await saveAnswer(entry.attemptId, entry.questionId, entry.answer, entry.flagged);
    await new Promise<void>((resolve, reject) => {
      const tx = db.transaction(STORE_NAME, 'readwrite');
      tx.objectStore(STORE_NAME).delete(entry.key);
      tx.oncomplete = () => resolve();
      tx.onerror = () => reject(tx.error);
    });
    synced += 1;
  }

  db.close();
  return synced;
}
