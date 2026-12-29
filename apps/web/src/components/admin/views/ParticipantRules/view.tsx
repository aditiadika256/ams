'use client';

import { useEffect, useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { apiClient } from '@/lib/api';
import { useAuthStore } from '@/store/useAuthStore';
import type { Program, ProgramBatch } from '@/types/sales';
import type { CohortGroup, ParticipantRoster } from '@/types/participants';

function getErrorMessage(error: unknown): string {
  if (typeof error === 'object' && error !== null && 'response' in error) {
    const response = error.response;
    if (typeof response === 'object' && response !== null && 'data' in response) {
      const data = response.data;
      if (typeof data === 'object' && data !== null) {
        if ('errors' in data && typeof data.errors === 'object' && data.errors !== null) {
          for (const messages of Object.values(data.errors)) {
            if (Array.isArray(messages)) {
              const firstMessage = messages.find((message): message is string => typeof message === 'string');
              if (firstMessage) return firstMessage;
            }
          }
        }

        if ('message' in data && typeof data.message === 'string') return data.message;
      }
    }
  }

  return error instanceof Error ? error.message : 'Terjadi kesalahan saat memuat roster.';
}

export default function ParticipantRulesView() {
  const canManage = useAuthStore((state) =>
    state.hasPermission(['component-participant.manage', 'manage_global_settings']),
  );
  const [programs, setPrograms] = useState<Program[]>([]);
  const [batches, setBatches] = useState<ProgramBatch[]>([]);
  const [programId, setProgramId] = useState('');
  const [batchId, setBatchId] = useState('');
  const [roster, setRoster] = useState<ParticipantRoster | null>(null);
  const [groupSize, setGroupSize] = useState('10');
  const [groupName, setGroupName] = useState('');
  const [editingGroup, setEditingGroup] = useState<CohortGroup | null>(null);
  const [editingName, setEditingName] = useState('');
  const [selectedAccess, setSelectedAccess] = useState<Record<number, string>>({});
  const [isLoadingPrograms, setIsLoadingPrograms] = useState(true);
  const [isLoadingBatches, setIsLoadingBatches] = useState(false);
  const [isLoadingRoster, setIsLoadingRoster] = useState(false);
  const [isSaving, setIsSaving] = useState(false);
  const [error, setError] = useState('');
  const selectedBatch = batches.find((batch) => String(batch.id) === batchId);

  useEffect(() => {
    let active = true;
    void apiClient.admin.programs.list({ per_page: 100 })
      .then((response) => {
        if (!active) return;
        const items = response.data?.data ?? [];
        setPrograms(items);
        setProgramId(items[0] ? String(items[0].id) : '');
      })
      .catch((requestError: unknown) => {
        if (active) setError(getErrorMessage(requestError));
      })
      .finally(() => {
        if (active) setIsLoadingPrograms(false);
      });

    return () => { active = false; };
  }, []);

  useEffect(() => {
    let active = true;
    setBatches([]);
    setBatchId('');
    setRoster(null);
    setError('');

    if (!programId) return () => { active = false; };

    setIsLoadingBatches(true);
    void apiClient.admin.programs.batches.list(Number(programId))
      .then((response) => {
        if (!active) return;
        const items = response.data ?? [];
        setBatches(items);
        setBatchId(items[0] ? String(items[0].id) : '');
      })
      .catch((requestError: unknown) => {
        if (active) setError(getErrorMessage(requestError));
      })
      .finally(() => {
        if (active) setIsLoadingBatches(false);
      });

    return () => { active = false; };
  }, [programId]);

  useEffect(() => {
    let active = true;
    setRoster(null);
    setError('');

    if (!programId || !batchId) return () => { active = false; };

    setIsLoadingRoster(true);
    void apiClient.admin.programs.participants.list(Number(programId), Number(batchId))
      .then((response) => {
        if (!active) return;
        if (!response.data) throw new Error('Data roster kosong dari API.');
        setRoster(response.data);
        setGroupSize(String(response.data.rule?.max_group_size ?? Math.min(10, selectedBatch?.capacity ?? 10)));
      })
      .catch((requestError: unknown) => {
        if (active) setError(getErrorMessage(requestError));
      })
      .finally(() => {
        if (active) setIsLoadingRoster(false);
      });

    return () => { active = false; };
  }, [programId, batchId, batches, selectedBatch?.capacity]);

  const refreshRoster = async () => {
    if (!programId || !batchId) return;
    const response = await apiClient.admin.programs.participants.list(
      Number(programId),
      Number(batchId),
    );
    if (!response.data) throw new Error('Data roster kosong dari API.');
    setRoster(response.data);
  };

  const mutate = async (action: () => Promise<unknown>): Promise<boolean> => {
    setIsSaving(true);
    setError('');
    try {
      await action();
      setSelectedAccess({});
      await refreshRoster();
      return true;
    } catch (requestError: unknown) {
      setError(getErrorMessage(requestError));
      return false;
    } finally {
      setIsSaving(false);
    }
  };

  const saveRule = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    await mutate(() =>
      apiClient.admin.programs.participants.updateRule(
        Number(programId),
        Number(batchId),
        Number(groupSize),
      ),
    );
  };

  const createGroup = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!groupName.trim()) return;
    if (await mutate(() =>
      apiClient.admin.programs.participants.createGroup(
        Number(programId),
        Number(batchId),
        groupName.trim(),
      ),
    )) setGroupName('');
  };

  const renameGroup = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!editingGroup || !editingName.trim()) return;
    if (await mutate(() =>
      apiClient.admin.programs.participants.updateGroup(
        Number(programId),
        Number(batchId),
        editingGroup.id,
        editingName.trim(),
      ),
    )) setEditingGroup(null);
  };

  const addMember = (groupId: number) => {
    const accessId = Number(selectedAccess[groupId]);
    if (!accessId) return;
    void mutate(() =>
      apiClient.admin.programs.participants.addMember(
        Number(programId),
        Number(batchId),
        groupId,
        accessId,
      ),
    );
  };

  const removeMember = (groupId: number, accessId: number) => {
    void mutate(() =>
      apiClient.admin.programs.participants.removeMember(
        Number(programId),
        Number(batchId),
        groupId,
        accessId,
      ),
    );
  };

  const setLeader = (groupId: number, accessId: number | null) => {
    void mutate(() =>
      apiClient.admin.programs.participants.setLeader(
        Number(programId),
        Number(batchId),
        groupId,
        accessId,
      ),
    );
  };

  const deleteGroup = (groupId: number) => {
    if (!window.confirm('Hapus grup kosong ini?')) return;
    void mutate(() =>
      apiClient.admin.programs.participants.deleteGroup(
        Number(programId),
        Number(batchId),
        groupId,
      ),
    );
  };

  const maxGroupSize = roster?.rule?.max_group_size ?? 0;

  return (
    <div className="space-y-8 p-6">
      <header className="max-w-3xl space-y-2">
        <p className="font-mono text-xs uppercase tracking-[0.16em] text-muted-foreground">
          Component Tool
        </p>
        <h1 className="font-serif text-3xl font-semibold tracking-tight text-foreground">
          Participant Rules
        </h1>
        <p className="text-sm leading-6 text-muted-foreground">
          Atur roster manual per batch dari peserta dengan ProgramAccess aktif. Role student atau mentor
          tidak menggantikan entitlement enrollment.
        </p>
      </header>

      <section className="grid gap-4 rounded-lg border border-border bg-card p-5 md:grid-cols-2">
        <label className="grid gap-2 text-sm font-medium">
          Program
          <select
            className="h-10 rounded-md border border-input bg-background px-3 text-sm"
            value={programId}
            onChange={(event) => setProgramId(event.target.value)}
            disabled={isLoadingPrograms}
          >
            {programs.map((program) => (
              <option key={program.id} value={program.id}>{program.name}</option>
            ))}
          </select>
        </label>
        <label className="grid gap-2 text-sm font-medium">
          Batch
          <select
            className="h-10 rounded-md border border-input bg-background px-3 text-sm"
            value={batchId}
            onChange={(event) => setBatchId(event.target.value)}
            disabled={isLoadingBatches || batches.length === 0}
          >
            {batches.map((batch) => (
              <option key={batch.id} value={batch.id}>{batch.name} · {batch.code}</option>
            ))}
          </select>
        </label>
      </section>

      {error && (
        <p role="alert" className="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
          {error}
        </p>
      )}

      {!isLoadingPrograms && programs.length === 0 && (
        <p className="text-sm text-muted-foreground">Belum ada program yang dapat dikelola.</p>
      )}
      {!isLoadingBatches && programId && batches.length === 0 && (
        <p className="text-sm text-muted-foreground">Program ini belum memiliki batch.</p>
      )}

      {batchId && (
        <>
          <form onSubmit={saveRule} className="flex flex-col gap-4 rounded-lg border border-border bg-card p-5 sm:flex-row sm:items-end">
            <label className="grid max-w-xs flex-1 gap-2 text-sm font-medium">
              Maksimum peserta per grup
              <Input
                type="number"
                min={1}
                max={selectedBatch?.capacity ?? 1000}
                value={groupSize}
                onChange={(event) => setGroupSize(event.target.value)}
                disabled={!canManage || isSaving}
                required
              />
            </label>
            {canManage && (
              <Button type="submit" disabled={isSaving || isLoadingRoster}>
                Simpan aturan
              </Button>
            )}
          </form>

          <section className="space-y-4">
            <div className="flex flex-wrap items-end justify-between gap-3">
              <div>
                <h2 className="font-serif text-xl font-semibold">Grup batch</h2>
                <p className="mt-1 text-sm text-muted-foreground">
                  {roster?.available_accesses.length ?? 0} akses aktif belum ditempatkan.
                </p>
              </div>
              {canManage && roster?.rule && (
                <form onSubmit={createGroup} className="flex gap-2">
                  <Input
                    value={groupName}
                    onChange={(event) => setGroupName(event.target.value)}
                    placeholder="Nama grup"
                    aria-label="Nama grup baru"
                    maxLength={120}
                    disabled={isSaving}
                    required
                  />
                  <Button type="submit" disabled={isSaving || !groupName.trim()}>Buat grup</Button>
                </form>
              )}
            </div>

            {isLoadingRoster ? (
              <p className="py-8 text-sm text-muted-foreground">Memuat roster…</p>
            ) : !roster?.rule ? (
              <p className="rounded-lg border border-dashed border-border px-5 py-8 text-sm text-muted-foreground">
                Simpan aturan ukuran grup untuk mulai membuat roster batch ini.
              </p>
            ) : roster.groups.length === 0 ? (
              <p className="rounded-lg border border-dashed border-border px-5 py-8 text-sm text-muted-foreground">
                Belum ada grup untuk batch ini.
              </p>
            ) : (
              <div className="grid gap-4 xl:grid-cols-2">
                {roster.groups.map((group) => (
                  <article key={group.id} className="space-y-4 rounded-lg border border-border bg-card p-5">
                    <div className="flex items-start justify-between gap-3">
                      {editingGroup?.id === group.id ? (
                        <form onSubmit={renameGroup} className="flex min-w-0 flex-1 gap-2">
                          <Input
                            value={editingName}
                            onChange={(event) => setEditingName(event.target.value)}
                            aria-label="Nama grup"
                            maxLength={120}
                            required
                          />
                          <Button type="submit" size="sm" disabled={isSaving}>Simpan</Button>
                          <Button type="button" size="sm" variant="outline" onClick={() => setEditingGroup(null)}>
                            Batal
                          </Button>
                        </form>
                      ) : (
                        <>
                          <div>
                            <h3 className="font-medium">{group.name}</h3>
                            <p className="mt-1 text-xs text-muted-foreground">
                              {group.member_count} / {maxGroupSize} peserta
                            </p>
                          </div>
                          {canManage && (
                            <div className="flex gap-2">
                              <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => { setEditingGroup(group); setEditingName(group.name); }}
                                disabled={isSaving}
                              >
                                Ubah nama
                              </Button>
                              {group.member_count === 0 && (
                                <Button type="button" size="sm" variant="outline" onClick={() => deleteGroup(group.id)} disabled={isSaving}>
                                  Hapus
                                </Button>
                              )}
                            </div>
                          )}
                        </>
                      )}
                    </div>

                    {group.members.length > 0 ? (
                      <ul className="divide-y divide-border border-y border-border">
                        {group.members.map((member) => (
                          <li key={member.program_access_id} className="flex items-center justify-between gap-3 py-3">
                            <div className="min-w-0">
                              <p className="truncate text-sm font-medium">{member.user.name}</p>
                              <p className="truncate text-xs text-muted-foreground">
                                {member.user.email} · {member.status}
                              </p>
                            </div>
                            {canManage && (
                              <div className="flex shrink-0 gap-2">
                                <Button
                                  type="button"
                                  size="sm"
                                  variant={member.is_leader ? 'secondary' : 'outline'}
                                  onClick={() => setLeader(group.id, member.is_leader ? null : member.program_access_id)}
                                  disabled={isSaving}
                                >
                                  {member.is_leader ? 'Ketua' : 'Jadikan ketua'}
                                </Button>
                                <Button
                                  type="button"
                                  size="sm"
                                  variant="outline"
                                  onClick={() => removeMember(group.id, member.program_access_id)}
                                  disabled={isSaving}
                                >
                                  Keluarkan
                                </Button>
                              </div>
                            )}
                          </li>
                        ))}
                      </ul>
                    ) : (
                      <p className="border-y border-border py-3 text-sm text-muted-foreground">
                        Belum ada peserta.
                      </p>
                    )}

                    {canManage && (
                      <div className="flex gap-2">
                        <select
                          className="h-10 min-w-0 flex-1 rounded-md border border-input bg-background px-3 text-sm"
                          value={selectedAccess[group.id] ?? ''}
                          onChange={(event) => setSelectedAccess((current) => ({ ...current, [group.id]: event.target.value }))}
                          aria-label={`Pilih peserta untuk ${group.name}`}
                          disabled={isSaving || roster.available_accesses.length === 0 || group.member_count >= maxGroupSize}
                        >
                          <option value="">Pilih peserta aktif</option>
                          {roster.available_accesses.map((access) => (
                            <option key={access.id} value={access.id}>
                              {access.user.name} · {access.user.email}
                            </option>
                          ))}
                        </select>
                        <Button
                          type="button"
                          variant="outline"
                          onClick={() => addMember(group.id)}
                          disabled={isSaving || !selectedAccess[group.id] || group.member_count >= maxGroupSize}
                        >
                          Tambahkan
                        </Button>
                      </div>
                    )}
                  </article>
                ))}
              </div>
            )}
          </section>
        </>
      )}
    </div>
  );
}
