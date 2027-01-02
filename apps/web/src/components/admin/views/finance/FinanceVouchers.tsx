'use client';

import { useCallback, useEffect, useMemo, useState } from 'react';
import { Check, Pencil, Plus, RefreshCw, Ticket, Wallet, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { apiClient, FinanceVoucher, ProgramReferralCommission, VoucherMutationPayload } from '@/lib/api';
import { getErrorMessage } from '@/lib/get-error-message';
import { alertActions } from '@/store/useAlertStore';
import { useAuthStore } from '@/store/useAuthStore';

type VoucherMentor = {
  id: number;
  specialization: string | null;
  user?: { id: number; name: string; email: string };
};

const emptyForm = (): VoucherMutationPayload => ({
  code: '',
  scope: 'program',
  discount_type: 'fixed',
  discount_value: '0',
  minimum_subtotal: '0',
  maximum_discount: null,
  usage_limit: null,
  starts_at: null,
  expires_at: null,
  is_active: true,
  referral_mentor_id: null,
  commission_rate: null,
});

function formatIDR(value: string | number): string {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(Number(value) || 0);
}

function dateValue(value: string | null | undefined): string {
  return value ? value.slice(0, 10) : '';
}

export default function FinanceVouchers() {
  const user = useAuthStore((state) => state.user);
  const canManage = Boolean(user?.roles?.includes('superadmin') || user?.permissions?.includes('finance-voucher.manage'));
  const [activeSection, setActiveSection] = useState<'vouchers' | 'commissions'>('vouchers');
  const [vouchers, setVouchers] = useState<FinanceVoucher[]>([]);
  const [commissions, setCommissions] = useState<ProgramReferralCommission[]>([]);
  const [mentors, setMentors] = useState<VoucherMentor[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [busyId, setBusyId] = useState<number | null>(null);
  const [dialogOpen, setDialogOpen] = useState(false);
  const [editingVoucher, setEditingVoucher] = useState<FinanceVoucher | null>(null);
  const [form, setForm] = useState<VoucherMutationPayload>(emptyForm);

  const loadData = useCallback(async () => {
    setIsLoading(true);
    try {
      const [voucherResponse, commissionResponse] = await Promise.all([
        apiClient.finance.vouchers.list({ per_page: 100 }),
        apiClient.finance.vouchers.commissions({ per_page: 100 }),
      ]);
      setVouchers(voucherResponse.data?.data ?? []);
      setCommissions(commissionResponse.data?.data ?? []);
    } catch (error) {
      alertActions.error('Gagal Memuat Voucher', getErrorMessage(error, 'Data voucher dan komisi tidak dapat dimuat.'));
    } finally {
      setIsLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadData();
    if (canManage) {
      apiClient.finance.vouchers.activeMentors()
        .then((response) => setMentors(response.data ?? []))
        .catch((error) => alertActions.error('Gagal Memuat Mentor', getErrorMessage(error, 'Daftar Mentor aktif tidak dapat dimuat.')));
    }
  }, [canManage, loadData]);

  const openCreateDialog = () => {
    setEditingVoucher(null);
    setForm(emptyForm());
    setDialogOpen(true);
  };

  const openEditDialog = (voucher: FinanceVoucher) => {
    setEditingVoucher(voucher);
    setForm({
      code: voucher.code,
      scope: voucher.scope,
      discount_type: voucher.discount_type,
      discount_value: voucher.discount_value,
      minimum_subtotal: voucher.minimum_subtotal,
      maximum_discount: voucher.maximum_discount,
      usage_limit: voucher.usage_limit,
      starts_at: dateValue(voucher.starts_at) || null,
      expires_at: dateValue(voucher.expires_at) || null,
      is_active: voucher.is_active,
      referral_mentor_id: voucher.referral_mentor_id,
      commission_rate: voucher.commission_rate,
    });
    setDialogOpen(true);
  };

  const saveVoucher = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setBusyId(editingVoucher?.id ?? -1);
    try {
      const payload = {
        ...form,
        code: form.code.trim().toUpperCase(),
        maximum_discount: form.maximum_discount || null,
        usage_limit: form.usage_limit ? Number(form.usage_limit) : null,
        referral_mentor_id: form.referral_mentor_id ? Number(form.referral_mentor_id) : null,
        commission_rate: form.referral_mentor_id ? form.commission_rate : null,
        starts_at: form.starts_at || null,
        expires_at: form.expires_at || null,
      };
      if (editingVoucher) {
        await apiClient.finance.vouchers.update(editingVoucher.id, payload);
        alertActions.success('Voucher Diperbarui', `${payload.code} berhasil diperbarui.`);
      } else {
        await apiClient.finance.vouchers.create(payload);
        alertActions.success('Voucher Dibuat', `${payload.code} berhasil dibuat.`);
      }
      setDialogOpen(false);
      await loadData();
    } catch (error) {
      alertActions.error('Gagal Menyimpan Voucher', getErrorMessage(error, 'Periksa kembali data voucher.'));
    } finally {
      setBusyId(null);
    }
  };

  const reviewCommission = async (commission: ProgramReferralCommission, decision: 'approve' | 'reject') => {
    let reason: string | undefined;
    if (decision === 'reject') {
      reason = window.prompt('Alasan penolakan komisi:')?.trim();
      if (!reason) return;
    } else if (!window.confirm(`Setujui komisi ${formatIDR(commission.commission_amount)} untuk ${commission.mentor?.user?.name ?? 'Mentor'}?`)) {
      return;
    }

    setBusyId(commission.id);
    try {
      if (decision === 'approve') {
        await apiClient.finance.vouchers.approveCommission(commission.id);
        alertActions.success('Komisi Disetujui', 'Saldo Mentor berhasil ditambahkan.');
      } else {
        await apiClient.finance.vouchers.rejectCommission(commission.id, reason!);
        alertActions.success('Komisi Ditolak', 'Keputusan Finance berhasil dicatat.');
      }
      await loadData();
    } catch (error) {
      alertActions.error('Gagal Meninjau Komisi', getErrorMessage(error, 'Komisi tidak dapat diperbarui.'));
    } finally {
      setBusyId(null);
    }
  };

  const pendingCount = useMemo(() => commissions.filter((item) => item.status === 'pending').length, [commissions]);

  return (
    <div className="space-y-6">
      <header className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 className="text-2xl font-semibold tracking-tight text-foreground">Voucher &amp; Referral</h2>
          <p className="mt-1 text-sm text-muted-foreground">Kelola kode promo Program dan tinjau komisi Mentor berdasarkan pembayaran aktual.</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" onClick={() => void loadData()} disabled={isLoading}>
            <RefreshCw className={`mr-2 size-4 ${isLoading ? 'animate-spin' : ''}`} /> Segarkan
          </Button>
          {canManage && activeSection === 'vouchers' && (
            <Button onClick={openCreateDialog}><Plus className="mr-2 size-4" /> Buat Voucher</Button>
          )}
        </div>
      </header>

      <div className="flex gap-2 border-b border-border">
        <button
          type="button"
          onClick={() => setActiveSection('vouchers')}
          className={`border-b-2 px-3 py-2 text-sm font-medium ${activeSection === 'vouchers' ? 'border-primary text-foreground' : 'border-transparent text-muted-foreground'}`}
        >
          <Ticket className="mr-2 inline size-4" /> Voucher
        </button>
        <button
          type="button"
          onClick={() => setActiveSection('commissions')}
          className={`border-b-2 px-3 py-2 text-sm font-medium ${activeSection === 'commissions' ? 'border-primary text-foreground' : 'border-transparent text-muted-foreground'}`}
        >
          <Wallet className="mr-2 inline size-4" /> Komisi Mentor
          {pendingCount > 0 && <span className="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-900">{pendingCount}</span>}
        </button>
      </div>

      {activeSection === 'vouchers' ? (
        <div className="overflow-hidden rounded-xl border border-border bg-card">
          <div className="overflow-x-auto">
            <table className="w-full min-w-[760px] text-left text-sm">
              <thead className="bg-muted/50 text-xs uppercase text-muted-foreground">
                <tr>
                  <th className="px-4 py-3">Kode</th>
                  <th className="px-4 py-3">Manfaat</th>
                  <th className="px-4 py-3">Referral Mentor</th>
                  <th className="px-4 py-3">Kuota</th>
                  <th className="px-4 py-3">Status</th>
                  {canManage && <th className="px-4 py-3">Aksi</th>}
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {vouchers.map((voucher) => (
                  <tr key={voucher.id}>
                    <td className="px-4 py-3 font-mono font-semibold">{voucher.code}<div className="mt-1 text-xs font-sans font-normal text-muted-foreground">{voucher.scope}</div></td>
                    <td className="px-4 py-3">{voucher.discount_type === 'percent' ? `${voucher.discount_value}%` : formatIDR(voucher.discount_value)}<div className="text-xs text-muted-foreground">Min. {formatIDR(voucher.minimum_subtotal)}</div></td>
                    <td className="px-4 py-3">{voucher.referral_mentor?.user?.name ?? '—'}{voucher.commission_rate && <div className="text-xs text-muted-foreground">{voucher.commission_rate}% komisi</div>}</td>
                    <td className="px-4 py-3">{voucher.used_count} terpakai{voucher.usage_limit ? ` / ${voucher.usage_limit}` : ' / tanpa batas'}<div className="text-xs text-muted-foreground">{voucher.reserved_count} tertahan</div></td>
                    <td className="px-4 py-3"><span className={`rounded-full px-2 py-1 text-xs ${voucher.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-muted text-muted-foreground'}`}>{voucher.is_active ? 'Aktif' : 'Nonaktif'}</span></td>
                    {canManage && <td className="px-4 py-3"><Button size="sm" variant="outline" onClick={() => openEditDialog(voucher)}><Pencil className="mr-1 size-3.5" /> Ubah</Button></td>}
                  </tr>
                ))}
                {!isLoading && vouchers.length === 0 && <tr><td className="px-4 py-10 text-center text-muted-foreground" colSpan={canManage ? 6 : 5}>Belum ada voucher.</td></tr>}
              </tbody>
            </table>
          </div>
        </div>
      ) : (
        <div className="overflow-hidden rounded-xl border border-border bg-card">
          <div className="overflow-x-auto">
            <table className="w-full min-w-[820px] text-left text-sm">
              <thead className="bg-muted/50 text-xs uppercase text-muted-foreground">
                <tr><th className="px-4 py-3">Mentor / Voucher</th><th className="px-4 py-3">Pembayaran</th><th className="px-4 py-3">Diterima</th><th className="px-4 py-3">Komisi</th><th className="px-4 py-3">Status</th>{canManage && <th className="px-4 py-3">Tinjau</th>}</tr>
              </thead>
              <tbody className="divide-y divide-border">
                {commissions.map((commission) => (
                  <tr key={commission.id}>
                    <td className="px-4 py-3">{commission.mentor?.user?.name ?? 'Mentor'}<div className="text-xs text-muted-foreground">{commission.voucher_redemption?.voucher?.code ?? 'Voucher'} · #{commission.payment_reference}</div></td>
                    <td className="px-4 py-3 capitalize">{commission.payment_type}</td>
                    <td className="px-4 py-3">{formatIDR(commission.received_amount)}</td>
                    <td className="px-4 py-3">{formatIDR(commission.commission_amount)}<div className="text-xs text-muted-foreground">{commission.commission_rate}%</div></td>
                    <td className="px-4 py-3"><span className="capitalize">{commission.status}</span>{commission.review_note && <div className="max-w-48 truncate text-xs text-muted-foreground" title={commission.review_note}>{commission.review_note}</div>}</td>
                    {canManage && <td className="px-4 py-3">{commission.status === 'pending' ? <div className="flex gap-2"><Button size="sm" disabled={busyId === commission.id} onClick={() => void reviewCommission(commission, 'approve')}><Check className="mr-1 size-3.5" /> Setujui</Button><Button size="sm" variant="outline" disabled={busyId === commission.id} onClick={() => void reviewCommission(commission, 'reject')}><X className="mr-1 size-3.5" /> Tolak</Button></div> : '—'}</td>}
                  </tr>
                ))}
                {!isLoading && commissions.length === 0 && <tr><td className="px-4 py-10 text-center text-muted-foreground" colSpan={canManage ? 6 : 5}>Belum ada catatan komisi.</td></tr>}
              </tbody>
            </table>
          </div>
        </div>
      )}

      <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
          <DialogHeader>
            <DialogTitle>{editingVoucher ? 'Ubah Voucher' : 'Buat Voucher'}</DialogTitle>
            <DialogDescription>Atur diskon checkout dan komisi referral Program. Komisi dibayarkan setelah persetujuan Finance.</DialogDescription>
          </DialogHeader>
          <form onSubmit={saveVoucher} className="grid gap-4 sm:grid-cols-2">
            <div className="space-y-2"><Label htmlFor="voucher-code">Kode</Label><Input id="voucher-code" value={form.code} onChange={(event) => setForm({ ...form, code: event.target.value })} required maxLength={100} /></div>
            <div className="space-y-2"><Label htmlFor="voucher-scope">Cakupan</Label><select id="voucher-scope" className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" value={form.scope} onChange={(event) => setForm({ ...form, scope: event.target.value as VoucherMutationPayload['scope'] })}><option value="program">Program</option><option value="store">Store</option><option value="all">Program &amp; Store</option></select></div>
            <div className="space-y-2"><Label htmlFor="voucher-discount-type">Jenis diskon</Label><select id="voucher-discount-type" className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" value={form.discount_type} onChange={(event) => setForm({ ...form, discount_type: event.target.value as VoucherMutationPayload['discount_type'] })}><option value="fixed">Nominal tetap (Rp)</option><option value="percent">Persentase (%)</option></select></div>
            <div className="space-y-2"><Label htmlFor="voucher-discount">Nilai diskon</Label><Input id="voucher-discount" type="number" min="0" step="0.01" value={form.discount_value} onChange={(event) => setForm({ ...form, discount_value: event.target.value })} required /></div>
            <div className="space-y-2"><Label htmlFor="voucher-minimum">Minimum belanja (Rp)</Label><Input id="voucher-minimum" type="number" min="0" step="0.01" value={form.minimum_subtotal} onChange={(event) => setForm({ ...form, minimum_subtotal: event.target.value })} required /></div>
            <div className="space-y-2"><Label htmlFor="voucher-maximum">Maksimum diskon (Rp, opsional)</Label><Input id="voucher-maximum" type="number" min="0.01" step="0.01" value={form.maximum_discount ?? ''} onChange={(event) => setForm({ ...form, maximum_discount: event.target.value || null })} /></div>
            <div className="space-y-2"><Label htmlFor="voucher-limit">Batas penggunaan</Label><Input id="voucher-limit" type="number" min="1" step="1" placeholder="Tanpa batas" value={form.usage_limit ?? ''} onChange={(event) => setForm({ ...form, usage_limit: event.target.value ? Number(event.target.value) : null })} /></div>
            <div className="space-y-2"><Label htmlFor="voucher-mentor">Referral Mentor (opsional)</Label><select id="voucher-mentor" className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm" value={form.referral_mentor_id ?? ''} onChange={(event) => setForm({ ...form, referral_mentor_id: event.target.value ? Number(event.target.value) : null, commission_rate: event.target.value ? form.commission_rate : null })}><option value="">Tanpa referral</option>{mentors.map((mentor) => <option key={mentor.id} value={mentor.id}>{mentor.user?.name ?? `Mentor #${mentor.id}`}</option>)}</select></div>
            {form.referral_mentor_id && <div className="space-y-2"><Label htmlFor="voucher-rate">Komisi referral (%)</Label><Input id="voucher-rate" type="number" min="0.01" max="100" step="0.01" value={form.commission_rate ?? ''} onChange={(event) => setForm({ ...form, commission_rate: event.target.value })} required /></div>}
            <div className="space-y-2"><Label htmlFor="voucher-start">Mulai</Label><Input id="voucher-start" type="date" value={dateValue(form.starts_at)} onChange={(event) => setForm({ ...form, starts_at: event.target.value || null })} /></div>
            <div className="space-y-2"><Label htmlFor="voucher-expiry">Berakhir</Label><Input id="voucher-expiry" type="date" value={dateValue(form.expires_at)} onChange={(event) => setForm({ ...form, expires_at: event.target.value || null })} /></div>
            <label className="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" checked={form.is_active} onChange={(event) => setForm({ ...form, is_active: event.target.checked })} /> Voucher aktif</label>
            <div className="flex justify-end gap-2 sm:col-span-2"><Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>Batal</Button><Button type="submit" disabled={busyId !== null}>{editingVoucher ? 'Simpan Perubahan' : 'Buat Voucher'}</Button></div>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
