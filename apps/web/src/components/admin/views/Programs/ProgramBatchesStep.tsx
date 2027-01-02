import { Plus, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import type { BatchDraft, InstallmentDraft, ProgramStepProps } from './wizard-types';

const emptyBatch = (): BatchDraft => ({
  name: '', code: '', mode: 'ONLINE', capacity: '', timezone: 'Asia/Makassar',
  location: '', registration_starts_at: '', registration_ends_at: '',
  starts_at: '', ends_at: '', price_override: '', allow_retakes: false,
  installment_overrides: [],
});

export function ProgramBatchesStep({ state, setState }: ProgramStepProps) {
  const update = (index: number, patch: Partial<BatchDraft>) => setState((current) => ({
    ...current,
    batches: current.batches.map((batch, batchIndex) => batchIndex === index ? { ...batch, ...patch } : batch),
  }));
  const updateInstallment = (batchIndex: number, term: InstallmentDraft, patch: Partial<InstallmentDraft> & { enabled?: boolean }) =>
    setState((current) => ({
      ...current,
      batches: current.batches.map((batch, index) => {
        if (index !== batchIndex) return batch;
        const existing = batch.installment_overrides.find((override) => override.term_number === term.term_number);
        const override = {
          ...(existing ?? { ...term, enabled: false }),
          ...patch,
        };
        return {
          ...batch,
          installment_overrides: [
            ...batch.installment_overrides.filter((item) => item.term_number !== term.term_number),
            override,
          ],
        };
      }),
    }));

  return (
    <div className="grid gap-4">
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
        <p className="text-sm text-muted-foreground">Batch opsional. Program on-demand dapat disimpan tanpa Batch.</p>
        <Button type="button" variant="outline" className="w-full sm:w-auto min-h-11 sm:min-h-10 text-xs" onClick={() => setState((current) => ({ ...current, batches: [...current.batches, emptyBatch()] }))}>
          <Plus className="mr-2 size-4" />Tambah batch
        </Button>
      </div>
      {state.batches.map((batch, index) => (
        <section key={`${batch.id ?? 'new'}-${index}`} className="grid gap-4 rounded-xl border border-border bg-card p-4 sm:p-5 md:grid-cols-2">
          <div className="grid gap-2">
            <Label htmlFor={`batch-name-${index}`} className="text-foreground">Nama</Label>
            <Input id={`batch-name-${index}`} value={batch.name} onChange={(event) => update(index, { name: event.target.value })} className="h-10 bg-background border-input text-foreground placeholder:text-muted-foreground" />
          </div>
          <div className="grid gap-2">
            <Label htmlFor={`batch-code-${index}`} className="text-foreground">Kode</Label>
            <Input id={`batch-code-${index}`} value={batch.code} onChange={(event) => update(index, { code: event.target.value.toUpperCase() })} className="h-10 font-mono bg-background border-input text-foreground" />
          </div>
          <div className="grid gap-2">
            <Label htmlFor={`batch-mode-${index}`} className="text-foreground">Mode</Label>
            <Select value={batch.mode} onValueChange={(mode) => update(index, { mode: mode as BatchDraft['mode'] })}>
              <SelectTrigger id={`batch-mode-${index}`} className="h-10 bg-background border-input text-foreground"><SelectValue /></SelectTrigger>
              <SelectContent className="bg-card border-border">
                <SelectItem value="ONLINE">Online</SelectItem>
                <SelectItem value="OFFLINE">Offline</SelectItem>
                <SelectItem value="HYBRID">Hybrid</SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div className="grid gap-2">
            <Label htmlFor={`batch-location-${index}`} className="text-foreground">Lokasi</Label>
            <Input id={`batch-location-${index}`} required={batch.mode !== 'ONLINE'} value={batch.location} onChange={(event) => update(index, { location: event.target.value })} className="h-10 bg-background border-input text-foreground placeholder:text-muted-foreground" />
          </div>
          <div className="grid gap-2">
            <Label htmlFor={`batch-registration-start-${index}`} className="text-foreground">Registrasi mulai</Label>
            <Input id={`batch-registration-start-${index}`} type="datetime-local" value={batch.registration_starts_at} onChange={(event) => update(index, { registration_starts_at: event.target.value })} className="h-10 bg-background border-input text-foreground" />
          </div>
          <div className="grid gap-2">
            <Label htmlFor={`batch-registration-end-${index}`} className="text-foreground">Registrasi selesai</Label>
            <Input id={`batch-registration-end-${index}`} type="datetime-local" value={batch.registration_ends_at} onChange={(event) => update(index, { registration_ends_at: event.target.value })} className="h-10 bg-background border-input text-foreground" />
          </div>
          <div className="grid gap-2">
            <Label htmlFor={`batch-start-${index}`} className="text-foreground">Mulai</Label>
            <Input id={`batch-start-${index}`} type="datetime-local" value={batch.starts_at} onChange={(event) => update(index, { starts_at: event.target.value })} className="h-10 bg-background border-input text-foreground" />
          </div>
          <div className="grid gap-2">
            <Label htmlFor={`batch-end-${index}`} className="text-foreground">Selesai</Label>
            <Input id={`batch-end-${index}`} type="datetime-local" value={batch.ends_at} onChange={(event) => update(index, { ends_at: event.target.value })} className="h-10 bg-background border-input text-foreground" />
          </div>
          <div className="grid gap-2">
            <Label htmlFor={`batch-capacity-${index}`} className="text-foreground">Kapasitas</Label>
            <Input id={`batch-capacity-${index}`} type="number" min="1" value={batch.capacity} onChange={(event) => update(index, { capacity: event.target.value })} className="h-10 bg-background border-input text-foreground" />
          </div>
          <div className="grid gap-2">
            <Label htmlFor={`batch-price-${index}`} className="text-foreground">Harga override</Label>
            <Input id={`batch-price-${index}`} type="number" min="0" step="0.01" value={batch.price_override} onChange={(event) => update(index, { price_override: event.target.value })} className="h-10 bg-background border-input text-foreground" />
          </div>
          <label className="flex min-h-11 items-center gap-3 text-sm text-foreground cursor-pointer">
            <input type="checkbox" checked={batch.allow_retakes} onChange={(event) => update(index, { allow_retakes: event.target.checked })} className="size-4 accent-primary" />
            Izinkan retake
          </label>
          {state.installments.length > 0 && (
            <div className="grid gap-3 sm:col-span-2">
              <h4 className="text-sm font-semibold text-foreground">Override cicilan Batch</h4>
              {state.installments.map((term) => {
                const override = batch.installment_overrides.find((item) => item.term_number === term.term_number);
                const enabled = override?.enabled ?? false;
                const value = override ?? { ...term, enabled: false };
                return (
                  <div key={term.term_number} className="grid gap-3 rounded-lg border border-border p-3 sm:grid-cols-2">
                    <label className="flex min-h-11 items-center gap-3 text-sm text-foreground sm:col-span-2">
                      <input
                        type="checkbox"
                        checked={enabled}
                        onChange={(event) => updateInstallment(index, term, { enabled: event.target.checked })}
                        className="size-4 accent-primary"
                      />
                      Override Termin {term.term_number}
                    </label>
                    {enabled && (
                      <>
                        <div className="grid gap-2">
                          <Label htmlFor={`batch-${index}-term-${term.term_number}-mode`}>Perhitungan nominal</Label>
                          <Select
                            value={value.amount_mode}
                            onValueChange={(amount_mode) => updateInstallment(index, term, { amount_mode: amount_mode as InstallmentDraft['amount_mode'] })}
                          >
                            <SelectTrigger id={`batch-${index}-term-${term.term_number}-mode`}><SelectValue /></SelectTrigger>
                            <SelectContent>
                              <SelectItem value="fixed">Nominal tetap (Rp)</SelectItem>
                              <SelectItem value="percentage">Persentase harga Batch</SelectItem>
                            </SelectContent>
                          </Select>
                        </div>
                        <div className="grid gap-2">
                          <Label htmlFor={`batch-${index}-term-${term.term_number}-amount`}>
                            {value.amount_mode === 'fixed' ? 'Nominal' : 'Persentase'}
                          </Label>
                          <Input
                            id={`batch-${index}-term-${term.term_number}-amount`}
                            type="number"
                            min="0.01"
                            max={value.amount_mode === 'percentage' ? '100' : undefined}
                            step="0.01"
                            value={value.amount_mode === 'fixed' ? value.amount : value.amount_percentage}
                            onChange={(event) => updateInstallment(index, term, value.amount_mode === 'fixed'
                              ? { amount: event.target.value }
                              : { amount_percentage: event.target.value })}
                          />
                        </div>
                        <div className="grid gap-2">
                          <Label htmlFor={`batch-${index}-term-${term.term_number}-due`}>Jatuh tempo (hari)</Label>
                          <Input
                            id={`batch-${index}-term-${term.term_number}-due`}
                            type="number"
                            min="0"
                            value={value.due_days_offset}
                            disabled={term.term_number === 1}
                            onChange={(event) => updateInstallment(index, term, { due_days_offset: event.target.value })}
                          />
                        </div>
                        <div className="grid gap-2">
                          <Label htmlFor={`batch-${index}-term-${term.term_number}-quota`}>Kuota sesi terbuka</Label>
                          <Input
                            id={`batch-${index}-term-${term.term_number}-quota`}
                            type="number"
                            min="0"
                            value={value.session_quota_unlock}
                            onChange={(event) => updateInstallment(index, term, { session_quota_unlock: event.target.value })}
                          />
                        </div>
                      </>
                    )}
                  </div>
                );
              })}
            </div>
          )}
          <div className="flex items-end justify-end">
            <Button type="button" variant="ghost" className="text-destructive hover:text-destructive hover:bg-destructive/10 min-h-10 text-xs" onClick={() => setState((current) => ({ ...current, batches: current.batches.filter((_, batchIndex) => batchIndex !== index) }))}>
              <Trash2 className="mr-2 size-4" />{batch.id ? 'Hapus dari editor' : 'Hapus'}
            </Button>
          </div>
        </section>
      ))}
    </div>
  );
}
