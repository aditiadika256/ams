'use client';

import { useCallback, useEffect, useState } from 'react';
import { Building2, CheckCircle2, Loader2, XCircle } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { apiClient } from '@/lib/api';
import { getErrorMessage } from '@/lib/get-error-message';
import { alertActions } from '@/store/useAlertStore';
import type { BranchChangeRequest } from '@/types/auth';

export function BranchChangeRequestsPanel() {
  const [requests, setRequests] = useState<BranchChangeRequest[]>([]);
  const [decisionNotes, setDecisionNotes] = useState<Record<number, string>>({});
  const [loading, setLoading] = useState(true);
  const [reviewingId, setReviewingId] = useState<number | null>(null);

  const fetchRequests = useCallback(async () => {
    try {
      setLoading(true);
      const response = await apiClient.admin.branchChangeRequests.list('pending');
      setRequests(response.data ?? []);
    } catch (error) {
      alertActions.error('Gagal Memuat Pengajuan', getErrorMessage(error, 'Antrean pengajuan cabang tidak dapat dimuat.'));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void fetchRequests();
  }, [fetchRequests]);

  const decide = async (request: BranchChangeRequest, decision: 'approve' | 'reject') => {
    try {
      setReviewingId(request.id);
      const note = decisionNotes[request.id]?.trim() || undefined;
      if (decision === 'approve') {
        await apiClient.admin.branchChangeRequests.approve(request.id, note);
      } else {
        await apiClient.admin.branchChangeRequests.reject(request.id, note);
      }
      alertActions.success(
        decision === 'approve' ? 'Pengajuan Disetujui' : 'Pengajuan Ditolak',
        `Pengajuan ${request.user?.name || `#${request.id}`} telah diputuskan.`
      );
      setDecisionNotes((previous) => {
        const next = { ...previous };
        delete next[request.id];
        return next;
      });
      await fetchRequests();
    } catch (error) {
      alertActions.error('Gagal Memproses Pengajuan', getErrorMessage(error, 'Keputusan tidak dapat disimpan.'));
    } finally {
      setReviewingId(null);
    }
  };

  const branchLabel = (branch?: BranchChangeRequest['from_branch']) =>
    branch?.name || 'Belum diatur';

  return (
    <Card className="space-y-4 border-chart-2/35 bg-card p-4 sm:p-5">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
            <Building2 className="size-4 text-primary" />
            Antrean Pengajuan Perubahan Cabang
          </h2>
          <p className="mt-1 text-xs text-muted-foreground">
            Pengajuan terlihat sesuai kewenangan cabang reviewer.
          </p>
        </div>
        <Badge variant="outline">{requests.length} menunggu</Badge>
      </div>

      {loading ? (
        <div className="flex items-center gap-2 py-4 text-sm text-muted-foreground">
          <Loader2 className="size-4 animate-spin" />
          Memuat antrean...
        </div>
      ) : requests.length === 0 ? (
        <p className="rounded-lg border border-dashed border-border p-4 text-sm text-muted-foreground">
          Tidak ada pengajuan yang menunggu keputusan.
        </p>
      ) : (
        <div className="space-y-3">
          {requests.map((request) => (
            <div key={request.id} className="space-y-3 rounded-xl border border-border p-3 sm:p-4">
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                  <p className="text-sm font-semibold text-foreground">
                    {request.user?.name || 'Pengguna'} <span className="font-normal text-muted-foreground">({request.user?.email})</span>
                  </p>
                  <p className="text-xs text-muted-foreground">
                    Diajukan {request.created_at ? new Date(request.created_at).toLocaleString('id-ID') : ''}
                  </p>
                </div>
                <Badge variant="outline">Menunggu</Badge>
              </div>
              <div className="grid gap-2 text-xs sm:grid-cols-2">
                {request.to_branch && (
                  <p>Cabang akun: {branchLabel(request.from_branch)} → <strong>{request.to_branch.name}</strong></p>
                )}
                {request.to_mentor_branch && (
                  <p>Cabang operasional mentor: {branchLabel(request.from_mentor_branch)} → <strong>{request.to_mentor_branch.name}</strong></p>
                )}
              </div>
              <p className="rounded-lg bg-muted/40 p-3 text-sm text-foreground">{request.reason}</p>
              <Input
                value={decisionNotes[request.id] ?? ''}
                onChange={(event) =>
                  setDecisionNotes((previous) => ({ ...previous, [request.id]: event.target.value }))
                }
                maxLength={2000}
                placeholder="Catatan keputusan (opsional)"
                aria-label={`Catatan keputusan pengajuan ${request.id}`}
                disabled={reviewingId !== null}
              />
              <div className="flex flex-wrap justify-end gap-2">
                <Button
                  type="button"
                  variant="outline"
                  onClick={() => void decide(request, 'reject')}
                  disabled={reviewingId !== null}
                >
                  {reviewingId === request.id ? <Loader2 className="mr-2 size-4 animate-spin" /> : <XCircle className="mr-2 size-4" />}
                  Tolak
                </Button>
                <Button
                  type="button"
                  onClick={() => void decide(request, 'approve')}
                  disabled={reviewingId !== null}
                >
                  {reviewingId === request.id ? <Loader2 className="mr-2 size-4 animate-spin" /> : <CheckCircle2 className="mr-2 size-4" />}
                  Setujui
                </Button>
              </div>
            </div>
          ))}
        </div>
      )}
    </Card>
  );
}
