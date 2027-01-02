import { Plus, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import type { InstallmentDraft, ProgramStepProps } from './wizard-types';

const emptyInstallment = (termNumber: number): InstallmentDraft => ({
  term_number: termNumber,
  title: '',
  amount_mode: 'fixed',
  amount: '',
  amount_percentage: '',
  due_days_offset: termNumber === 1 ? '0' : '',
  session_quota_unlock: '0',
});

export function ProgramInstallmentsStep({ state, setState }: ProgramStepProps) {
  const update = (index: number, patch: Partial<InstallmentDraft>) => setState((current) => ({
    ...current,
    installments: current.installments.map((term, termIndex) => (
      termIndex === index ? { ...term, ...patch } : term
    )),
  }));

  return (
    <div className="grid gap-4">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <p className="text-sm text-muted-foreground">
          Cicilan opsional. Pembayaran penuh tetap tersedia; termin pertama dibayar saat checkout.
        </p>
        <Button
          type="button"
          variant="outline"
          className="min-h-11 text-xs sm:min-h-10"
          disabled={state.installments.length >= 20}
          onClick={() => setState((current) => ({
            ...current,
            installments: [...current.installments, emptyInstallment(current.installments.length + 1)],
          }))}
        >
          <Plus className="mr-2 size-4" />Tambah termin
        </Button>
      </div>

      {state.installments.length === 0 ? (
        <p className="rounded-xl border border-dashed border-border p-6 text-center text-sm text-muted-foreground">
          Program ini hanya menawarkan pembayaran penuh.
        </p>
      ) : state.installments.map((term, index) => (
        <section key={term.term_number} className="grid gap-4 rounded-xl border border-border bg-card p-4 sm:grid-cols-2">
          <div className="flex items-center justify-between sm:col-span-2">
            <h3 className="text-sm font-semibold text-foreground">Termin {term.term_number}</h3>
            <Button
              type="button"
              variant="ghost"
              aria-label={`Hapus termin ${term.term_number}`}
              className="min-h-10 text-destructive hover:text-destructive"
              onClick={() => setState((current) => ({
                ...current,
                installments: current.installments
                  .filter((_, termIndex) => termIndex !== index)
                  .map((remaining, termIndex) => ({ ...remaining, term_number: termIndex + 1 })),
              }))}
            >
              <Trash2 className="size-4" />
            </Button>
          </div>
          <div className="grid gap-2">
            <Label htmlFor={`installment-title-${index}`}>Nama termin</Label>
            <Input
              id={`installment-title-${index}`}
              value={term.title}
              onChange={(event) => update(index, { title: event.target.value })}
              placeholder={index === 0 ? 'Uang muka' : `Termin ${term.term_number}`}
            />
          </div>
          <div className="grid gap-2">
            <Label htmlFor={`installment-amount-mode-${index}`}>Perhitungan nominal</Label>
            <Select
              value={term.amount_mode}
              onValueChange={(amount_mode) => update(index, { amount_mode: amount_mode as InstallmentDraft['amount_mode'] })}
            >
              <SelectTrigger id={`installment-amount-mode-${index}`}><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value="fixed">Nominal tetap (Rp)</SelectItem>
                <SelectItem value="percentage">Persentase dari harga dasar</SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div className="grid gap-2">
            <Label htmlFor={`installment-amount-${index}`}>
              {term.amount_mode === 'fixed' ? 'Nominal' : 'Persentase'}
            </Label>
            <Input
              id={`installment-amount-${index}`}
              type="number"
              min="0.01"
              max={term.amount_mode === 'percentage' ? '100' : undefined}
              step={term.amount_mode === 'percentage' ? '0.01' : '0.01'}
              value={term.amount_mode === 'fixed' ? term.amount : term.amount_percentage}
              onChange={(event) => update(index, term.amount_mode === 'fixed'
                ? { amount: event.target.value }
                : { amount_percentage: event.target.value })}
              required
            />
          </div>
          <div className="grid gap-2">
            <Label htmlFor={`installment-due-offset-${index}`}>Jatuh tempo (hari dari konfirmasi)</Label>
            <Input
              id={`installment-due-offset-${index}`}
              type="number"
              min="0"
              value={term.due_days_offset}
              onChange={(event) => update(index, { due_days_offset: event.target.value })}
              required
            />
          </div>
          <div className="grid gap-2">
            <Label htmlFor={`installment-quota-${index}`}>Kuota sesi yang terbuka</Label>
            <Input
              id={`installment-quota-${index}`}
              type="number"
              min="0"
              value={term.session_quota_unlock}
              onChange={(event) => update(index, { session_quota_unlock: event.target.value })}
              required
            />
          </div>
          {index === 0 && (
            <p className="text-xs text-muted-foreground sm:col-span-2">
              Jatuh tempo termin pertama harus 0 hari. Keterlambatan pembayaran tidak menggeser termin berikutnya.
            </p>
          )}
        </section>
      ))}
    </div>
  );
}
