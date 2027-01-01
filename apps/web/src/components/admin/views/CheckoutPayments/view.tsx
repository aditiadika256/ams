'use client';

import { FormEvent, useCallback, useEffect, useState } from 'react';
import { Loader2, Pencil, Plus, RefreshCw, Save, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageLoader } from '@/components/ui/loaders';
import { getErrorMessage } from '@/lib/get-error-message';
import { apiClient, type PaymentAccount } from '@/lib/api';
import { alertActions } from '@/store/useAlertStore';

const emptyForm = {
  bank_name: '',
  account_holder: '',
  account_number: '',
  is_active: true,
  sort_order: 0,
};

export default function CheckoutPaymentsView() {
  const [accounts, setAccounts] = useState<PaymentAccount[]>([]);
  const [form, setForm] = useState(emptyForm);
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [saveError, setSaveError] = useState<string | null>(null);

  const loadAccounts = useCallback(async () => {
    setLoading(true);
    setLoadError(null);
    try {
      const response = await apiClient.admin.paymentAccounts.list();
      if (!Array.isArray(response.data)) {
        throw new Error('Respons daftar rekening pembayaran tidak valid.');
      }
      setAccounts(response.data);
    } catch (error: unknown) {
      const message = getErrorMessage(error, 'Gagal memuat rekening pembayaran.');
      setLoadError(message);
      alertActions.error('Gagal Memuat', message);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadAccounts();
  }, [loadAccounts]);

  const resetForm = () => {
    setSelectedId(null);
    setForm(emptyForm);
    setSaveError(null);
  };

  const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setSaving(true);
    setSaveError(null);

    try {
      const payload = {
        ...form,
        sort_order: Number(form.sort_order),
      };
      const response = selectedId
        ? await apiClient.admin.paymentAccounts.update(selectedId, payload)
        : await apiClient.admin.paymentAccounts.create(payload);

      const savedAccount = response.data;
      if (!savedAccount) {
        throw new Error('Respons penyimpanan rekening pembayaran tidak valid.');
      }

      setAccounts((current) => {
        const updated = selectedId
          ? current.map((account) => account.id === savedAccount.id ? savedAccount : account)
          : [...current, savedAccount];
        return updated.sort((a, b) => a.sort_order - b.sort_order || a.id - b.id);
      });
      resetForm();
      alertActions.success('Rekening Disimpan', 'Data rekening pembayaran berhasil diperbarui.');
    } catch (error: unknown) {
      const message = getErrorMessage(error, 'Gagal menyimpan rekening pembayaran.');
      setSaveError(message);
      alertActions.error('Gagal Menyimpan', message);
    } finally {
      setSaving(false);
    }
  };

  const editAccount = (account: PaymentAccount) => {
    setSelectedId(account.id);
    setForm({
      bank_name: account.bank_name,
      account_holder: account.account_holder,
      account_number: account.account_number,
      is_active: account.is_active,
      sort_order: account.sort_order,
    });
    setSaveError(null);
  };

  const toggleAccount = async (account: PaymentAccount) => {
    setSaving(true);
    setSaveError(null);
    try {
      const response = await apiClient.admin.paymentAccounts.update(account.id, {
        is_active: !account.is_active,
      });
      const updatedAccount = response.data;
      if (!updatedAccount) {
        throw new Error('Respons perubahan status rekening tidak valid.');
      }
      setAccounts((current) => current.map((item) => item.id === account.id ? updatedAccount : item));
      alertActions.success('Status Diperbarui', 'Status rekening pembayaran berhasil diperbarui.');
    } catch (error: unknown) {
      const message = getErrorMessage(error, 'Gagal mengubah status rekening.');
      setSaveError(message);
      alertActions.error('Gagal Menyimpan', message);
    } finally {
      setSaving(false);
    }
  };

  if (loading) {
    return <div className="py-16"><PageLoader text="Memuat rekening pembayaran..." /></div>;
  }

  return (
    <section className="space-y-6" aria-labelledby="checkout-payments-title">
      <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 id="checkout-payments-title" className="text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
            Rekening Pembayaran
          </h2>
          <p className="mt-1 text-sm text-muted-foreground">
            Kelola rekening transfer yang digunakan bersama oleh checkout Program dan Store.
          </p>
        </div>
        <Button type="button" variant="outline" onClick={() => void loadAccounts()} className="min-h-10">
          <RefreshCw className="mr-2 size-4" /> Segarkan
        </Button>
      </div>

      {loadError ? (
        <div role="alert" className="rounded-xl border border-destructive/30 bg-destructive/5 p-5">
          <p className="text-sm text-destructive">{loadError}</p>
          <Button type="button" variant="outline" onClick={() => void loadAccounts()} className="mt-4 min-h-10">
            <RefreshCw className="mr-2 size-4" /> Coba Lagi
          </Button>
        </div>
      ) : (
        <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(20rem,0.8fr)]">
          <div className="overflow-hidden rounded-xl border border-border bg-card">
            <div className="border-b border-border px-5 py-4">
              <h3 className="font-semibold text-foreground">Rekening Terdaftar</h3>
            </div>
            {accounts.length === 0 ? (
              <p className="p-5 text-sm text-muted-foreground">Belum ada rekening pembayaran.</p>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full min-w-[38rem] text-left text-sm">
                  <thead className="bg-muted/50 text-muted-foreground">
                    <tr>
                      <th scope="col" className="px-5 py-3 font-medium">Bank / Pemilik</th>
                      <th scope="col" className="px-5 py-3 font-medium">Nomor rekening</th>
                      <th scope="col" className="px-5 py-3 font-medium">Status</th>
                      <th scope="col" className="px-5 py-3 font-medium">Aksi</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {accounts.map((account) => (
                      <tr key={account.id}>
                        <td className="px-5 py-4">
                          <p className="font-medium text-foreground">{account.bank_name}</p>
                          <p className="text-muted-foreground">{account.account_holder}</p>
                        </td>
                        <td className="px-5 py-4 font-mono text-foreground">{account.account_number}</td>
                        <td className="px-5 py-4">
                          <span className={account.is_active
                            ? 'rounded-full bg-primary/10 px-2.5 py-1 text-xs font-medium text-primary'
                            : 'rounded-full bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground'}>
                            {account.is_active ? 'Aktif' : 'Nonaktif'}
                          </span>
                        </td>
                        <td className="px-5 py-4">
                          <div className="flex items-center gap-2">
                            <Button type="button" variant="outline" size="sm" onClick={() => editAccount(account)} disabled={saving}>
                              <Pencil className="mr-1.5 size-3.5" /> Edit
                            </Button>
                            <Button type="button" variant="outline" size="sm" onClick={() => void toggleAccount(account)} disabled={saving}>
                              {account.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                            </Button>
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>

          <div className="rounded-xl border border-border bg-card p-5 sm:p-6">
            <div className="mb-5 flex items-center justify-between gap-3">
              <h3 className="font-semibold text-foreground">
                {selectedId ? 'Edit Rekening' : 'Tambah Rekening'}
              </h3>
              {selectedId ? (
                <Button type="button" variant="ghost" size="sm" onClick={resetForm} disabled={saving}>
                  <X className="mr-1.5 size-4" /> Batal
                </Button>
              ) : null}
            </div>
            <form onSubmit={handleSubmit} className="space-y-4">
              <div className="space-y-2">
                <Label htmlFor="bank-name">Nama bank</Label>
                <Input id="bank-name" required maxLength={100} value={form.bank_name}
                  onChange={(event) => setForm({ ...form, bank_name: event.target.value })} disabled={saving} />
              </div>
              <div className="space-y-2">
                <Label htmlFor="account-holder">Nama pemilik rekening</Label>
                <Input id="account-holder" required maxLength={150} value={form.account_holder}
                  onChange={(event) => setForm({ ...form, account_holder: event.target.value })} disabled={saving} />
              </div>
              <div className="space-y-2">
                <Label htmlFor="account-number">Nomor rekening</Label>
                <Input id="account-number" required maxLength={100} value={form.account_number}
                  onChange={(event) => setForm({ ...form, account_number: event.target.value })} disabled={saving} />
              </div>
              <div className="space-y-2">
                <Label htmlFor="sort-order">Urutan tampil</Label>
                <Input id="sort-order" type="number" min={0} max={65535} step={1} required value={form.sort_order}
                  onChange={(event) => setForm({ ...form, sort_order: Number(event.target.value) })} disabled={saving} />
              </div>
              <label className="flex items-center gap-2 text-sm text-foreground">
                <input type="checkbox" checked={form.is_active}
                  onChange={(event) => setForm({ ...form, is_active: event.target.checked })} disabled={saving}
                  className="size-4 accent-primary" />
                Tampilkan sebagai rekening aktif
              </label>
              {saveError ? <p role="alert" className="text-sm text-destructive">{saveError}</p> : null}
              <Button type="submit" disabled={saving} className="min-h-10">
                {saving ? <Loader2 className="mr-2 size-4 animate-spin" /> : selectedId ? <Save className="mr-2 size-4" /> : <Plus className="mr-2 size-4" />}
                {selectedId ? 'Simpan Perubahan' : 'Tambah Rekening'}
              </Button>
            </form>
          </div>
        </div>
      )}
    </section>
  );
}
