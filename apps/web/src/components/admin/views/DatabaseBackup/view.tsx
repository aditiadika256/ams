'use client';

import { useCallback, useEffect, useMemo, useState } from 'react';
import {
  AlertTriangle,
  Archive,
  CheckCircle2,
  Clock3,
  Database,
  Download,
  FileSpreadsheet,
  Plus,
  RefreshCw,
  RotateCcw,
  ShieldCheck,
  Trash2,
  Upload,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { getErrorMessage } from '@/lib/get-error-message';
import {
  apiService,
  type DatabaseBackup,
  type DatabaseBackupIndex,
  type DatabaseSpreadsheetEntity,
  type DatabaseSpreadsheetPreview,
} from '@/lib/api';
import { alertActions } from '@/store/useAlertStore';
import { useAuthStore } from '@/store/useAuthStore';

function formatBytes(bytes: number | null): string {
  if (bytes === null) return '—';
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / 1024 / 1024).toFixed(2)} MB`;
}

function downloadBlob(blob: Blob, fileName: string): void {
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = fileName;
  link.click();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function statusLabel(status: string): string {
  return ({
    verified: 'Terverifikasi',
    pending: 'Diproses',
    failed: 'Gagal',
    deleted: 'Dihapus',
  } as Record<string, string>)[status] ?? status;
}

export default function DatabaseBackupView() {
  const canCreate = useAuthStore((state) => state.hasPermission([
    'database-backup.create',
    'manage_global_settings',
  ]));
  const canDownload = useAuthStore((state) => state.hasPermission([
    'database-backup.download',
    'manage_global_settings',
  ]));
  const canRestore = useAuthStore((state) => state.hasPermission([
    'database-backup.restore',
    'manage_global_settings',
  ]));
  const canDelete = useAuthStore((state) => state.hasPermission([
    'database-backup.delete',
    'manage_global_settings',
  ]));
  const canManageUsers = useAuthStore((state) => state.hasPermission([
    'manage_users_global',
    'manage_global_settings',
  ]));
  const canManageBranches = useAuthStore((state) => state.hasPermission([
    'manage_branches',
    'manage_global_settings',
  ]));
  const spreadsheetEntities = useMemo(
    () => [
      ...(canManageUsers ? [{ value: 'users' as const, label: 'Users' }] : []),
      ...(canManageBranches ? [{ value: 'branches' as const, label: 'Branches' }] : []),
    ],
    [canManageBranches, canManageUsers],
  );
  const [index, setIndex] = useState<DatabaseBackupIndex | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [isBusy, setIsBusy] = useState(false);
  const [createDialogOpen, setCreateDialogOpen] = useState(false);
  const [restoreBackup, setRestoreBackup] = useState<DatabaseBackup | null>(null);
  const [restorePhrase, setRestorePhrase] = useState('');
  const [deleteBackup, setDeleteBackup] = useState<DatabaseBackup | null>(null);
  const [spreadsheetEntity, setSpreadsheetEntity] = useState<DatabaseSpreadsheetEntity>('users');
  const [spreadsheetFile, setSpreadsheetFile] = useState<File | null>(null);
  const [spreadsheetPreview, setSpreadsheetPreview] = useState<DatabaseSpreadsheetPreview | null>(null);
  const [applyDialogOpen, setApplyDialogOpen] = useState(false);

  const fetchIndex = useCallback(async () => {
    setIsLoading(true);
    setLoadError(null);
    try {
      const response = await apiService.databaseBackup.index();
      if (!response?.success || !response.data) {
        throw new Error(response?.message || 'Respons indeks backup tidak valid.');
      }
      setIndex(response.data);
    } catch (error: unknown) {
      const message = getErrorMessage(error, 'Gagal memuat indeks backup database.');
      setLoadError(message);
      alertActions.error('Gagal Memuat Backup', message);
    } finally {
      setIsLoading(false);
    }
  }, []);

  useEffect(() => {
    void fetchIndex();
  }, [fetchIndex]);

  useEffect(() => {
    if (!spreadsheetEntities.some((option) => option.value === spreadsheetEntity)) {
      setSpreadsheetEntity(spreadsheetEntities[0]?.value ?? 'users');
    }
  }, [spreadsheetEntities, spreadsheetEntity]);

  const handleCreate = async () => {
    setIsBusy(true);
    try {
      const response = await apiService.databaseBackup.create();
      if (!response?.success) {
        throw new Error(response?.message || 'Backup database gagal dibuat.');
      }
      alertActions.success('Backup Terverifikasi', response.message || 'Backup berhasil dibuat.');
      setCreateDialogOpen(false);
      await fetchIndex();
    } catch (error: unknown) {
      alertActions.error('Backup Gagal', getErrorMessage(error, 'Gagal membuat backup database.'));
    } finally {
      setIsBusy(false);
    }
  };

  const handleDownload = async (backup: DatabaseBackup) => {
    setIsBusy(true);
    try {
      const blob = await apiService.databaseBackup.download(backup.id);
      downloadBlob(blob, backup.file_name);
      alertActions.success('Unduhan Dimulai', 'File backup privat sedang diunduh.');
      await fetchIndex();
    } catch (error: unknown) {
      alertActions.error('Unduhan Gagal', getErrorMessage(error, 'Gagal mengunduh backup database.'));
    } finally {
      setIsBusy(false);
    }
  };

  const handleRestore = async () => {
    if (!restoreBackup || restorePhrase !== `RESTORE ${restoreBackup.id}`) return;

    setIsBusy(true);
    try {
      const response = await apiService.databaseBackup.restore(restoreBackup.id);
      if (!response?.success) {
        throw new Error(response?.message || 'Restore database gagal.');
      }
      alertActions.success('Restore Selesai', response.message || 'Snapshot pra-restore tersimpan.');
      setRestoreBackup(null);
      setRestorePhrase('');
      await fetchIndex();
    } catch (error: unknown) {
      alertActions.error('Restore Gagal', getErrorMessage(error, 'Gagal memulihkan backup database.'));
    } finally {
      setIsBusy(false);
    }
  };

  const handleDelete = async () => {
    if (!deleteBackup) return;

    setIsBusy(true);
    try {
      const response = await apiService.databaseBackup.delete(deleteBackup.id);
      if (!response?.success) {
        throw new Error(response?.message || 'Penghapusan file backup gagal.');
      }
      alertActions.success('File Backup Dihapus', response.message || 'Indeks riwayat tetap dipertahankan.');
      setDeleteBackup(null);
      await fetchIndex();
    } catch (error: unknown) {
      alertActions.error('Penghapusan Gagal', getErrorMessage(error, 'Gagal menghapus file backup.'));
    } finally {
      setIsBusy(false);
    }
  };

  const handleExport = async () => {
    try {
      const blob = await apiService.databaseSpreadsheet.export(spreadsheetEntity);
      downloadBlob(blob, `ams-${spreadsheetEntity}.csv`);
    } catch (error: unknown) {
      alertActions.error('Ekspor Gagal', getErrorMessage(error, 'Gagal mengekspor data CSV.'));
    }
  };

  const handlePreview = async () => {
    if (!spreadsheetFile) return;

    setIsBusy(true);
    setSpreadsheetPreview(null);
    try {
      const response = await apiService.databaseSpreadsheet.preview(spreadsheetEntity, spreadsheetFile);
      if (!response?.success || !response.data) {
        throw new Error(response?.message || 'Pratinjau spreadsheet gagal dibuat.');
      }
      setSpreadsheetPreview(response.data);
      alertActions.success('Pratinjau Siap', 'Periksa baris dan perubahan sebelum menerapkan impor.');
    } catch (error: unknown) {
      alertActions.error('Pratinjau Gagal', getErrorMessage(error, 'File CSV tidak dapat dipratinjau.'));
    } finally {
      setIsBusy(false);
    }
  };

  const handleApply = async () => {
    if (!spreadsheetFile || !spreadsheetPreview || spreadsheetPreview.error_count > 0) return;

    setIsBusy(true);
    try {
      const response = await apiService.databaseSpreadsheet.apply(
        spreadsheetEntity,
        spreadsheetFile,
        spreadsheetPreview,
      );
      if (!response?.success) {
        throw new Error(response?.message || 'Impor spreadsheet gagal diterapkan.');
      }
      alertActions.success(
        'Impor Selesai',
        `${response.data?.updated ?? 0} baris diperbarui; data akun sensitif tidak diubah.`,
      );
      setApplyDialogOpen(false);
      setSpreadsheetFile(null);
      setSpreadsheetPreview(null);
      await fetchIndex();
    } catch (error: unknown) {
      alertActions.error('Impor Gagal', getErrorMessage(error, 'Gagal menerapkan impor spreadsheet.'));
    } finally {
      setIsBusy(false);
    }
  };

  return (
    <div className="space-y-6 p-4 md:p-6">
      <header className="flex flex-col justify-between gap-4 md:flex-row md:items-center">
        <div className="flex items-center gap-3">
          <div className="rounded-xl border border-primary/20 bg-primary/10 p-2.5 text-primary">
            <Database className="size-6" aria-hidden="true" />
          </div>
          <div>
            <h1 className="text-xl font-bold tracking-tight text-foreground">Backup &amp; Restore</h1>
            <p className="text-sm text-muted-foreground">
              Arsip PostgreSQL terenkripsi, privat, dan diverifikasi sebelum dapat dipulihkan.
            </p>
          </div>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" onClick={() => void fetchIndex()} disabled={isLoading || isBusy}>
            <RefreshCw className={`mr-2 size-4 ${isLoading ? 'animate-spin' : ''}`} />
            Segarkan
          </Button>
          {canCreate && (
            <Button onClick={() => setCreateDialogOpen(true)} disabled={isBusy}>
              <Plus className="mr-2 size-4" />
              Buat backup
            </Button>
          )}
        </div>
      </header>

      {loadError && (
        <div role="alert" className="rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive">
          {loadError}
        </div>
      )}

      <section className="grid gap-3 sm:grid-cols-3">
        <div className="rounded-xl border border-border bg-card p-4">
          <p className="text-xs text-muted-foreground">Database aktif</p>
          <p className="mt-1 flex items-center gap-2 font-semibold">
            <Database className="size-4 text-primary" />
            {index?.engine ?? 'Memuat...'}
          </p>
        </div>
        <div className="rounded-xl border border-border bg-card p-4">
          <p className="text-xs text-muted-foreground">Backup terverifikasi</p>
          <p className="mt-1 font-semibold">
            {index?.backups.filter((backup) => backup.status === 'verified').length ?? '—'}
          </p>
        </div>
        <div className="rounded-xl border border-border bg-card p-4">
          <p className="text-xs text-muted-foreground">Penyimpanan &amp; retensi</p>
          <p className="mt-1 text-sm font-semibold">R2 privat · hapus manual</p>
        </div>
      </section>

      <section className="space-y-3">
        <div className="flex items-center gap-2">
          <Archive className="size-4 text-primary" />
          <h2 className="text-sm font-semibold">Indeks backup</h2>
        </div>
        <div className="overflow-hidden rounded-xl border border-border bg-card">
          <div className="overflow-x-auto">
            <table className="w-full min-w-[850px] text-left text-xs">
              <thead className="border-b border-border bg-muted text-[10px] uppercase tracking-wider text-muted-foreground">
                <tr>
                  <th className="px-4 py-3">Dibuat</th>
                  <th className="px-4 py-3">Jenis / status</th>
                  <th className="px-4 py-3">Ukuran &amp; integritas</th>
                  <th className="px-4 py-3">Pembuat</th>
                  <th className="px-4 py-3">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border/60">
                {index?.backups.map((backup) => (
                  <tr key={backup.id} className="align-top hover:bg-muted/30">
                    <td className="whitespace-nowrap px-4 py-3 text-muted-foreground">
                      {backup.created_at ? new Date(backup.created_at).toLocaleString('id-ID') : '—'}
                      {backup.source_backup_id && (
                        <div className="mt-1 text-[10px]">Snapshot untuk backup #{backup.source_backup_id}</div>
                      )}
                    </td>
                    <td className="px-4 py-3">
                      <div className="font-medium text-foreground">{backup.type}</div>
                      <Badge variant={backup.status === 'verified' ? 'default' : 'outline'} className="mt-1">
                        {backup.status === 'verified' && <CheckCircle2 className="mr-1 size-3" />}
                        {statusLabel(backup.status)}
                      </Badge>
                    </td>
                    <td className="max-w-[360px] px-4 py-3">
                      <div>{formatBytes(backup.size_bytes)} · {backup.database_driver}</div>
                      <div className="mt-1 break-all font-mono text-[10px] text-muted-foreground">
                        SHA-256: {backup.sha256 ?? 'belum tersedia'}
                      </div>
                      {backup.verified_at && (
                        <div className="mt-1 text-[10px] text-muted-foreground">
                          Diverifikasi {new Date(backup.verified_at).toLocaleString('id-ID')}
                        </div>
                      )}
                    </td>
                    <td className="px-4 py-3">{backup.created_by?.name ?? 'Tidak tersedia'}</td>
                    <td className="px-4 py-3">
                      <div className="flex flex-wrap gap-1.5">
                        {canDownload && backup.status === 'verified' && (
                          <Button size="sm" variant="outline" onClick={() => void handleDownload(backup)} disabled={isBusy}>
                            <Download className="mr-1.5 size-3.5" /> Unduh
                          </Button>
                        )}
                        {canRestore && backup.status === 'verified' && (
                          <Button
                            size="sm"
                            variant="outline"
                            onClick={() => {
                              setRestoreBackup(backup);
                              setRestorePhrase('');
                            }}
                            disabled={isBusy}
                          >
                            <RotateCcw className="mr-1.5 size-3.5" /> Restore
                          </Button>
                        )}
                        {canDelete && backup.status !== 'deleted' && (
                          <Button size="sm" variant="destructive" onClick={() => setDeleteBackup(backup)} disabled={isBusy}>
                            <Trash2 className="mr-1.5 size-3.5" /> Hapus
                          </Button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
                {!isLoading && index?.backups.length === 0 && (
                  <tr>
                    <td colSpan={5} className="p-8 text-center text-muted-foreground">
                      Belum ada backup. Buat backup pertama untuk memulai.
                    </td>
                  </tr>
                )}
                {isLoading && !index && (
                  <tr>
                    <td colSpan={5} className="p-8 text-center text-muted-foreground">Memuat indeks backup...</td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
        <p className="text-xs text-muted-foreground">
          Maksimal 100 arsip terbaru. Unduhan memeriksa ulang ukuran dan checksum; menghapus file tidak menghapus riwayat.
        </p>
      </section>

      <section className="space-y-3">
        <div className="flex items-center gap-2">
          <Clock3 className="size-4 text-primary" />
          <h2 className="text-sm font-semibold">Riwayat operasi backup</h2>
        </div>
        <div className="overflow-hidden rounded-xl border border-border bg-card">
          <div className="overflow-x-auto">
            <table className="w-full min-w-[700px] text-left text-xs">
              <thead className="border-b border-border bg-muted text-[10px] uppercase tracking-wider text-muted-foreground">
                <tr>
                  <th className="px-4 py-3">Waktu</th>
                  <th className="px-4 py-3">Operasi</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3">Operator</th>
                  <th className="px-4 py-3">Hasil</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border/60">
                {index?.history.map((event) => (
                  <tr key={event.id}>
                    <td className="whitespace-nowrap px-4 py-3 text-muted-foreground">
                      {new Date(event.created_at).toLocaleString('id-ID')}
                    </td>
                    <td className="px-4 py-3 font-mono">{event.action}</td>
                    <td className="px-4 py-3">
                      <Badge variant={event.status === 'success' ? 'default' : 'destructive'}>
                        {event.status}
                      </Badge>
                    </td>
                    <td className="px-4 py-3">{event.triggered_user?.name ?? 'Tidak tersedia'}</td>
                    <td className="max-w-xs truncate px-4 py-3 text-muted-foreground">
                      {event.output_details?.message || event.output_details?.error || '—'}
                    </td>
                  </tr>
                ))}
                {!isLoading && index?.history.length === 0 && (
                  <tr><td colSpan={5} className="p-6 text-center text-muted-foreground">Belum ada riwayat operasi.</td></tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
      </section>

      {spreadsheetEntities.length > 0 && (
        <section className="space-y-4 rounded-xl border border-border bg-card p-5">
          <div className="flex items-start gap-3">
            <FileSpreadsheet className="mt-0.5 size-5 text-primary" />
            <div>
              <h2 className="text-sm font-semibold">Transfer data spreadsheet</h2>
              <p className="mt-1 text-xs text-muted-foreground">
                CSV untuk Excel/Sheets; tahap ini hanya mendukung Users dan Branches. Kolom identitas tidak dapat diubah.
              </p>
            </div>
          </div>
          <div className="grid gap-3 lg:grid-cols-[200px_minmax(0,1fr)_auto_auto] lg:items-end">
            <label className="space-y-1.5 text-xs font-medium">
              Data
              <select
                className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                value={spreadsheetEntity}
                onChange={(event) => {
                  setSpreadsheetEntity(event.target.value as DatabaseSpreadsheetEntity);
                  setSpreadsheetFile(null);
                  setSpreadsheetPreview(null);
                }}
              >
                {spreadsheetEntities.map((option) => (
                  <option key={option.value} value={option.value}>{option.label}</option>
                ))}
              </select>
            </label>
            <label className="space-y-1.5 text-xs font-medium">
              File CSV untuk pratinjau dan impor
              <input
                type="file"
                accept=".csv,.txt,text/csv,text/plain"
                className="block h-10 w-full rounded-md border border-input bg-background px-2 py-1.5 text-xs file:mr-3 file:rounded file:border-0 file:bg-muted file:px-2 file:py-1 file:text-xs"
                onChange={(event) => {
                  setSpreadsheetFile(event.target.files?.[0] ?? null);
                  setSpreadsheetPreview(null);
                }}
              />
            </label>
            <Button variant="outline" onClick={() => void handleExport()} disabled={isBusy}>
              <Download className="mr-2 size-4" /> Ekspor CSV
            </Button>
            <Button onClick={() => void handlePreview()} disabled={!spreadsheetFile || isBusy}>
              {isBusy ? <RefreshCw className="mr-2 size-4 animate-spin" /> : <Upload className="mr-2 size-4" />}
              Pratinjau impor
            </Button>
          </div>
          {spreadsheetPreview && (
            <div className="space-y-3 rounded-lg border border-border bg-muted/30 p-4">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="text-xs">
                  <strong>{spreadsheetPreview.valid_rows}</strong> baris valid dari {spreadsheetPreview.total_rows}
                  {' · '}
                  <strong className={spreadsheetPreview.error_count ? 'text-destructive' : 'text-emerald-700 dark:text-emerald-400'}>
                    {spreadsheetPreview.error_count} kesalahan
                  </strong>
                </div>
                <Button
                  size="sm"
                  onClick={() => setApplyDialogOpen(true)}
                  disabled={spreadsheetPreview.error_count > 0 || !spreadsheetFile || isBusy}
                >
                  Terapkan impor
                </Button>
              </div>
              {spreadsheetPreview.error_count > 0 && (
                <ul className="space-y-1 text-xs text-destructive" role="alert">
                  {spreadsheetPreview.errors.map((error, position) => (
                    <li key={`${error.line}-${position}`}>Baris {error.line}: {error.message}</li>
                  ))}
                </ul>
              )}
              {spreadsheetPreview.preview.length > 0 && (
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-xs">
                    <thead>
                      <tr className="border-b border-border text-muted-foreground">
                        <th className="py-2 pr-3">Baris</th>
                        <th className="py-2 pr-3">Status</th>
                        <th className="py-2">Kolom yang berubah</th>
                      </tr>
                    </thead>
                    <tbody>
                      {spreadsheetPreview.preview.map((row) => (
                        <tr key={row.line} className="border-b border-border/50">
                          <td className="py-2 pr-3">{row.line}</td>
                          <td className="py-2 pr-3">{row.status}</td>
                          <td className="py-2">{row.changed_fields.join(', ') || 'Tidak ada perubahan'}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
              <p className="text-[11px] text-muted-foreground">
                Hanya 25 baris pertama ditampilkan. Akun user tidak mengubah email, password, PIN, role, atau token.
              </p>
            </div>
          )}
        </section>
      )}

      <Dialog open={createDialogOpen} onOpenChange={setCreateDialogOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Buat dan verifikasi backup?</DialogTitle>
            <DialogDescription>
              Database PostgreSQL akan diekspor, dienkripsi, disimpan pada R2 privat, lalu checksum dan arsipnya diverifikasi.
              Proses dapat berjalan cukup lama untuk database besar.
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setCreateDialogOpen(false)} disabled={isBusy}>Batal</Button>
            <Button onClick={() => void handleCreate()} disabled={isBusy}>
              {isBusy ? <RefreshCw className="mr-2 size-4 animate-spin" /> : <ShieldCheck className="mr-2 size-4" />}
              Buat backup
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog
        open={restoreBackup !== null}
        onOpenChange={(open) => {
          if (!open && !isBusy) {
            setRestoreBackup(null);
            setRestorePhrase('');
          }
        }}
      >
        <DialogContent>
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              <AlertTriangle className="size-5 text-destructive" /> Pulihkan database aktif
            </DialogTitle>
            <DialogDescription>
              Restore mengganti data database aktif. Sistem akan membuat snapshot pra-restore terlebih dahulu.
              Ketik <strong>RESTORE {restoreBackup?.id}</strong> untuk melanjutkan.
            </DialogDescription>
          </DialogHeader>
          <input
            aria-label="Konfirmasi restore"
            className="h-10 rounded-md border border-input bg-background px-3 text-sm"
            value={restorePhrase}
            onChange={(event) => setRestorePhrase(event.target.value)}
            placeholder={`RESTORE ${restoreBackup?.id ?? ''}`}
          />
          <DialogFooter>
            <Button variant="outline" onClick={() => setRestoreBackup(null)} disabled={isBusy}>Batal</Button>
            <Button
              variant="destructive"
              onClick={() => void handleRestore()}
              disabled={isBusy || !restoreBackup || restorePhrase !== `RESTORE ${restoreBackup?.id}`}
            >
              {isBusy && <RefreshCw className="mr-2 size-4 animate-spin" />}
              Pulihkan database
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={deleteBackup !== null} onOpenChange={(open) => !open && !isBusy && setDeleteBackup(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Hapus file backup?</DialogTitle>
            <DialogDescription>
              File <strong>{deleteBackup?.file_name}</strong> akan dihapus dari penyimpanan privat. Indeks dan log riwayat tetap ada.
              Tindakan ini tidak dapat dibatalkan.
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setDeleteBackup(null)} disabled={isBusy}>Batal</Button>
            <Button variant="destructive" onClick={() => void handleDelete()} disabled={isBusy}>
              {isBusy && <RefreshCw className="mr-2 size-4 animate-spin" />}
              Hapus file
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={applyDialogOpen} onOpenChange={(open) => !isBusy && setApplyDialogOpen(open)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Terapkan perubahan spreadsheet?</DialogTitle>
            <DialogDescription>
              {spreadsheetPreview?.valid_rows} baris akan divalidasi kembali dan diterapkan hanya jika file dan data sumber
              masih sama dengan pratinjau. Kolom identitas serta kredensial akun tidak akan diubah.
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setApplyDialogOpen(false)} disabled={isBusy}>Batal</Button>
            <Button onClick={() => void handleApply()} disabled={isBusy || spreadsheetPreview?.error_count !== 0}>
              {isBusy && <RefreshCw className="mr-2 size-4 animate-spin" />}
              Saya memahami, terapkan
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
