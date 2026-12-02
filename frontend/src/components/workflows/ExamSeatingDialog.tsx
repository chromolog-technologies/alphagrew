/** Allocate students of an exam across halls and show the seat list. */
import { useEffect, useState } from 'react';
import { ApiError } from '../../api/apiError';
import { workflowsApi, type SeatingPlan } from '../../api/workflowsApi';
import { Button, Dialog, DialogContent, DialogHeader, DialogTitle, Input } from '../ui';

export function ExamSeatingDialog({ examId, examName, open, onClose, canAllocate = true }: { examId: number | null; examName: string; open: boolean; onClose: () => void; canAllocate?: boolean }) {
  const [name, setName] = useState('Hall A');
  const [capacity, setCapacity] = useState('40');
  const [plan, setPlan] = useState<SeatingPlan | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [mySeat, setMySeat] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (!open || examId == null) return;
    if (canAllocate) {
      workflowsApi.seating(examId).then((response) => setPlan(response.data)).catch(() => setPlan(null));
    } else {
      workflowsApi.mySeat(examId).then((response) => setMySeat(response.data ? `${response.data.hall} · ${response.data.seat}` : 'No seat allocated yet.')).catch(() => setMySeat('Your seat could not be loaded.'));
    }
  }, [open, examId, canAllocate]);

  const allocate = async () => {
    if (examId == null) return;
    setBusy(true);
    setMessage(null);
    try {
      const response = await workflowsApi.allocateSeating(examId, [{ name, capacity: Number(capacity) }]);
      setPlan(response.data);
      setMessage(`${response.data.seated} students seated.`);
    } catch (error) {
      setMessage(error instanceof ApiError ? error.message : 'Seating could not be allocated.');
    } finally {
      setBusy(false);
    }
  };

  return (
    <Dialog open={open} onOpenChange={(next) => { if (!next) onClose(); }}>
      <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Hall seating · {examName}</DialogTitle>
        </DialogHeader>
        <p className="text-sm text-muted-foreground">Students in this exam's semester and course are seated in registration-number order.</p>
        {mySeat ? <p className="text-sm">{mySeat}</p> : null}
        {canAllocate ? (
          <div className="flex gap-2">
            <Input value={name} onChange={(e) => setName(e.target.value)} aria-label="Hall name" />
            <Input value={capacity} onChange={(e) => setCapacity(e.target.value)} aria-label="Capacity" className="w-24" />
            <Button type="button" onClick={allocate} disabled={busy}>Allocate</Button>
          </div>
        ) : null}
        {message ? <p className="text-sm">{message}</p> : null}
        {plan?.halls.map((hall) => (
          <div key={hall.id}>
            <h3 className="text-sm font-semibold">{hall.name}</h3>
            <ul className="text-sm text-muted-foreground">
              {hall.seats.map((seat) => <li key={seat.seat}>{seat.seat} · {seat.name} · {seat.registrationNumber}</li>)}
            </ul>
          </div>
        ))}
      </DialogContent>
    </Dialog>
  );
}
