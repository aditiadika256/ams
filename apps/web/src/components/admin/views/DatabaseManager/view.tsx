'use client';

import { useCallback, useEffect, useState } from 'react';
import {
  Activity,
  AlertTriangle,
  Clock,
  Database,
  RefreshCw,
  RotateCw,
  Server,
  Zap,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { getErrorMessage } from '@/lib/get-error-message';
import {
  apiService,
  type DatabaseMaintenanceAction,
  type DatabaseManagerMetrics,
} from '@/lib/api';
import { alertActions } from '@/store/useAlertStore';
import { useAuthStore } from '@/store/useAuthStore';

const actionLabels: Record<DatabaseMaintenanceAction, string> = {
  clear_cache: 'Bersihkan cache aplikasi',
  reindex_transactions: 'Re-index wallet transactions',
  vacuum_analyze: 'Vacuum & analyze wallet transactions',
};

const actionConfirmations: Record<DatabaseMaintenanceAction, string> = {
  clear_cache:
    'Invalidate cache menu, katalog program, mentor, dan tema. OTP, token proctoring, serta cache lain tidak dihapus. Lanjutkan?',
  reindex_transactions:
    'Re-index wallet_transactions secara concurrent. Operasi dapat memakai I/O database selama berjalan. Lanjutkan?',
  vacuum_analyze:
    'Jalankan VACUUM (ANALYZE) pada wallet_transactions. Operasi dapat memakai I/O database selama berjalan. Lanjutkan?',
};

export default function DatabaseManagerView() {
  const canExecute = useAuthStore((state) => state.hasPermission([
    'database-manager.execute',
    'manage_global_settings',
  ]));
  const [metrics, setMetrics] = useState<DatabaseManagerMetrics | null>(null);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [isExecutingAction, setIsExecutingAction] = useState<DatabaseMaintenanceAction | null>(null);

  const fetchMetrics = useCallback(async () => {
    setIsLoading(true);
    setLoadError(null);
    try {
      const response = await apiService.databaseManager.getMetrics();
      if (!response?.data) {
        throw new Error('Respons metrik database tidak valid.');
      }
      setMetrics(response.data);
    } catch (error: unknown) {
      const message = getErrorMessage(error, 'Gagal memuat metrik database.');
      setLoadError(message);
      alertActions.error('Gagal Memuat Data Manager', message);
    } finally {
      setIsLoading(false);
    }
  }, []);

  useEffect(() => {
    void fetchMetrics();
  }, [fetchMetrics]);

  const handleAction = async (action: DatabaseMaintenanceAction) => {
    if (!window.confirm(actionConfirmations[action])) return;

    setIsExecutingAction(action);
    try {
      const response = await apiService.databaseManager.executeAction(action);
      if (!response?.success) {
        throw new Error(response?.message || 'Aksi pemeliharaan database gagal dijalankan.');
      }
      alertActions.success('Pemeliharaan Selesai', response.message || actionLabels[action]);
      await fetchMetrics();
    } catch (error: unknown) {
      alertActions.error(
        'Pemeliharaan Gagal',
        getErrorMessage(error, 'Gagal menjalankan aksi pemeliharaan database.'),
      );
    } finally {
      setIsExecutingAction(null);
    }
  };

  return (
    <div className="space-y-6 p-6">
      <div className="flex flex-col justify-between gap-4 md:flex-row md:items-center">
        <div className="flex items-center gap-2">
          <div className="rounded-xl border border-primary/20 bg-primary/10 p-2 text-primary">
            <Database className="size-6" />
          </div>
          <div>
            <h1 className="flex items-center gap-2 text-xl font-bold tracking-tight text-foreground">
              Database Manager
              <Badge variant="outline">{metrics?.engine || 'Database'}</Badge>
            </h1>
            <p className="text-xs text-muted-foreground">
              Koneksi, ukuran tabel, dan pemeliharaan database yang diizinkan.
            </p>
          </div>
        </div>

        <Button
          variant="outline"
          size="sm"
          onClick={() => void fetchMetrics()}
          disabled={isLoading || isExecutingAction !== null}
          className="h-9 bg-card text-xs"
        >
          <RefreshCw className={`mr-1.5 size-3.5 ${isLoading ? 'animate-spin' : ''}`} />
          Segarkan
        </Button>
      </div>

      {loadError && (
        <div role="alert" className="rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive">
          {loadError}
        </div>
      )}

      <section className="rounded-xl border border-border bg-card p-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="flex items-center gap-2">
            <Activity className="size-4 text-primary" />
            <span className="text-sm font-semibold">Koneksi database</span>
          </div>
          <div className="flex items-center gap-3">
            <Badge variant="outline">
              {metrics?.connection.status === 'connected' ? 'Terhubung' : 'Belum diverifikasi'}
            </Badge>
            {metrics && (
              <span className="text-xs text-muted-foreground">
                {metrics.connection.latency_ms} ms
              </span>
            )}
          </div>
        </div>
      </section>

      <section className="space-y-3">
        <div className="flex items-center gap-1.5">
          <Server className="size-4 text-primary" />
          <h2 className="text-sm font-semibold">
            {metrics?.maintenance_supported ? 'Tabel pada schema aktif' : 'Tabel inti'}
          </h2>
          {metrics?.maintenance_supported && (
            <span className="ml-auto text-[11px] text-muted-foreground">
              Jumlah baris merupakan estimasi katalog PostgreSQL.
            </span>
          )}
        </div>

        <div className="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-4">
          {metrics?.tables.map((table) => (
            <div
              key={table.table_name}
              className="flex items-center justify-between gap-3 rounded-xl border border-border bg-card p-3.5"
            >
              <div className="min-w-0">
                <div className="truncate font-mono text-xs font-semibold text-foreground">
                  {table.table_name}
                </div>
                <div className="mt-1 text-[11px] text-muted-foreground">
                  {table.row_count === null
                    ? 'Jumlah baris tidak tersedia'
                    : `${table.row_count_estimated ? '~' : ''}${table.row_count.toLocaleString()} baris`}
                  <span className="mx-1">|</span>
                  {table.size_bytes === null
                    ? 'ukuran tidak tersedia'
                    : `${(table.size_bytes / 1024 / 1024).toFixed(2)} MB`}
                </div>
                {table.changes_since_analyze !== undefined && (
                  <div className="mt-1 text-[10px] text-muted-foreground">
                    {table.changes_since_analyze.toLocaleString()} perubahan sejak analyze
                    {table.last_analyzed_at
                      ? ` | terakhir ${new Date(table.last_analyzed_at).toLocaleDateString()}`
                      : ' | belum dianalisis'}
                  </div>
                )}
              </div>
              <Badge variant="outline" className="shrink-0 text-[9px]">
                {table.status}
              </Badge>
            </div>
          ))}
          {metrics && metrics.tables.length === 0 && (
            <p className="col-span-full rounded-xl border border-border bg-card p-6 text-center text-sm text-muted-foreground">
              Statistik katalog tabel tidak tersedia untuk driver ini.
            </p>
          )}
          {isLoading && !metrics && (
            <p className="col-span-full rounded-xl border border-border bg-card p-6 text-center text-sm text-muted-foreground">
              Memuat statistik database...
            </p>
          )}
        </div>
      </section>

      {canExecute && (
        <section className="space-y-4 rounded-xl border border-border bg-card p-5">
          <div>
            <h2 className="flex items-center gap-1.5 text-sm font-semibold">
              <Zap className="size-4 text-primary" /> Pemeliharaan
            </h2>
            <p className="mt-1 text-[11px] text-muted-foreground">
              Setiap aksi dikonfirmasi dan dicatat. Maintenance PostgreSQL hanya bekerja pada
              wallet_transactions.
            </p>
          </div>

          <div className="flex flex-wrap gap-2">
            {(Object.keys(actionLabels) as DatabaseMaintenanceAction[]).map((action) => {
              const postgresOnly = action !== 'clear_cache';
              const disabled = isExecutingAction !== null
                || (postgresOnly && !metrics?.maintenance_supported);

              return (
                <Button
                  key={action}
                  size="sm"
                  variant="outline"
                  onClick={() => void handleAction(action)}
                  disabled={disabled}
                  className="h-9 text-xs"
                >
                  {isExecutingAction === action
                    ? <RefreshCw className="mr-1.5 size-3 animate-spin" />
                    : <RotateCw className="mr-1.5 size-3" />}
                  {actionLabels[action]}
                </Button>
              );
            })}
          </div>

          {metrics && !metrics.maintenance_supported && (
            <p className="flex items-center gap-1.5 text-xs text-amber-700 dark:text-amber-400">
              <AlertTriangle className="size-3.5" />
              Re-index dan VACUUM/ANALYZE hanya tersedia pada PostgreSQL.
            </p>
          )}
        </section>
      )}

      <section className="space-y-3 pt-2">
        <h2 className="flex items-center gap-1.5 text-sm font-semibold">
          <Clock className="size-4 text-primary" /> Riwayat pemeliharaan
        </h2>

        <div className="overflow-hidden rounded-xl border border-border bg-card">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="border-b border-border bg-muted text-[10px] uppercase tracking-wider text-muted-foreground">
                <tr>
                  <th className="px-4 py-3">Waktu</th>
                  <th className="px-4 py-3">Aksi</th>
                  <th className="px-4 py-3">Durasi</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3">Operator</th>
                  <th className="px-4 py-3">Hasil</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border/30">
                {!metrics?.recent_logs.length ? (
                  <tr>
                    <td colSpan={6} className="p-8 text-center text-muted-foreground">
                      Belum ada log pemeliharaan database.
                    </td>
                  </tr>
                ) : metrics.recent_logs.map((log) => (
                  <tr key={log.id} className="hover:bg-muted/30">
                    <td className="whitespace-nowrap px-4 py-3 text-muted-foreground">
                      {new Date(log.created_at).toLocaleString()}
                    </td>
                    <td className="px-4 py-3 font-mono font-semibold text-primary">
                      {log.action}
                    </td>
                    <td className="whitespace-nowrap px-4 py-3 font-mono text-muted-foreground">
                      {log.execution_time_ms} ms
                    </td>
                    <td className="px-4 py-3">
                      <Badge variant="outline" className="text-[9px]">
                        {log.status.toUpperCase()}
                      </Badge>
                    </td>
                    <td className="px-4 py-3 font-medium text-foreground">
                      {log.triggered_user?.name || 'Pengguna tidak tersedia'}
                    </td>
                    <td className="max-w-xs truncate px-4 py-3 text-[11px] text-muted-foreground">
                      {log.output_details?.message || log.output_details?.error || '—'}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      </section>
    </div>
  );
}
