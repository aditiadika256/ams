'use client';

import { FormEvent, useCallback, useEffect, useState } from 'react';
import { Clock3, Loader2, RefreshCw, Save } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageLoader } from '@/components/ui/loaders';
import { getErrorMessage } from '@/lib/get-error-message';
import { apiClient } from '@/lib/api';
import { alertActions } from '@/store/useAlertStore';
import { useAuthStore } from '@/store/useAuthStore';

interface PointPolicy {
  expiry_days: number;
}

export default function StorePointsView() {
  const canManage = useAuthStore((state) => state.hasPermission([
    'store-points.manage',
    'manage_global_settings',
  ]));
  const [policy, setPolicy] = useState<PointPolicy | null>(null);
  const [expiryDays, setExpiryDays] = useState('180');
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [saveError, setSaveError] = useState<string | null>(null);

  const loadPolicy = useCallback(async () => {
    setLoading(true);
    setLoadError(null);
    try {
      const response = await apiClient.admin.store.pointPolicy();
      if (!response.data) {
        throw new Error('Respons kebijakan masa berlaku poin tidak valid.');
      }
      setPolicy(response.data);
      setExpiryDays(String(response.data.expiry_days));
    } catch (error: unknown) {
      const message = getErrorMessage(error, 'Gagal memuat kebijakan masa berlaku poin.');
      setLoadError(message);
      alertActions.error('Gagal Memuat', message);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadPolicy();
  }, [loadPolicy]);

  const numericExpiryDays = Number(expiryDays);
  const isValidExpiryDays = Number.isInteger(numericExpiryDays)
    && numericExpiryDays >= 1
    && numericExpiryDays <= 3650;

  const handleSave = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!isValidExpiryDays) {
      setSaveError('Masukkan angka bulat antara 1 dan 3650 hari.');
      return;
    }

    setSaving(true);
    setSaveError(null);
    try {
      const response = await apiClient.admin.store.updatePointPolicy(numericExpiryDays);
      if (!response.data) {
        throw new Error('Respons kebijakan masa berlaku poin tidak valid.');
      }
      setPolicy(response.data);
      setExpiryDays(String(response.data.expiry_days));
      alertActions.success('Kebijakan Diperbarui', 'Masa berlaku poin berhasil diperbarui.');
    } catch (error: unknown) {
      const message = getErrorMessage(error, 'Gagal menyimpan kebijakan masa berlaku poin.');
      setSaveError(message);
      alertActions.error('Gagal Menyimpan', message);
    } finally {
      setSaving(false);
    }
  };

  if (loading) {
    return (
      <div className="py-16">
        <PageLoader text="Memuat kebijakan poin..." />
      </div>
    );
  }

  if (loadError || !policy) {
    return (
      <section className="space-y-4" aria-labelledby="store-points-title">
        <div>
          <h2 id="store-points-title" className="text-2xl font-semibold tracking-tight text-foreground">
            Pengaturan Poin Store
          </h2>
        </div>
        <div role="alert" className="rounded-xl border border-destructive/30 bg-destructive/5 p-5">
          <p className="text-sm text-destructive">{loadError || 'Kebijakan poin belum tersedia.'}</p>
          <Button type="button" variant="outline" onClick={() => void loadPolicy()} className="mt-4 min-h-10">
            <RefreshCw className="mr-2 size-4" /> Coba Lagi
          </Button>
        </div>
      </section>
    );
  }

  return (
    <section className="space-y-6" aria-labelledby="store-points-title">
      <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 id="store-points-title" className="text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
            Pengaturan Poin Store
          </h2>
          <p className="mt-1 text-sm text-muted-foreground">
            Atur masa berlaku poin dari setiap aktivitas earn.
          </p>
        </div>
        <Button type="button" variant="outline" onClick={() => void loadPolicy()} className="min-h-10">
          <RefreshCw className="mr-2 size-4" /> Segarkan
        </Button>
      </div>

      <div className="max-w-2xl rounded-xl border border-border bg-card p-5 sm:p-6">
        <div className="mb-5 flex items-start gap-3">
          <div className="rounded-lg bg-primary/10 p-2 text-primary" aria-hidden="true">
            <Clock3 className="size-5" />
          </div>
          <div>
            <h3 className="font-semibold text-foreground">Masa berlaku poin</h3>
            <p className="mt-1 text-sm text-muted-foreground">
              Poin akan kedaluwarsa sesuai durasi sejak tanggal diperoleh.
            </p>
          </div>
        </div>

        <form onSubmit={handleSave} className="space-y-5">
          <div className="space-y-2">
            <Label htmlFor="point-expiry-days">Durasi masa berlaku (hari)</Label>
            <div className="flex max-w-sm items-center gap-3">
              <Input
                id="point-expiry-days"
                type="number"
                min={1}
                max={3650}
                step={1}
                inputMode="numeric"
                value={expiryDays}
                onChange={(event) => {
                  setExpiryDays(event.target.value);
                  setSaveError(null);
                }}
                disabled={!canManage || saving}
                aria-describedby="point-expiry-help"
                className="min-h-11"
              />
              <span className="text-sm text-muted-foreground">hari</span>
            </div>
            <p id="point-expiry-help" className="text-sm text-muted-foreground">
              Berlaku untuk poin yang diperoleh setelah kebijakan disimpan. Poin lama tidak diubah.
            </p>
          </div>

          {saveError ? (
            <p role="alert" className="text-sm text-destructive">{saveError}</p>
          ) : null}

          <Button
            type="submit"
            disabled={!canManage || saving || !isValidExpiryDays || numericExpiryDays === policy.expiry_days}
            className="min-h-10"
          >
            {saving ? <Loader2 className="mr-2 size-4 animate-spin" /> : <Save className="mr-2 size-4" />}
            Simpan Kebijakan
          </Button>
        </form>
      </div>
    </section>
  );
}
