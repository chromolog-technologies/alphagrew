/** Department skill gaps, class preparation, interview review and mentor notes. */
import { useEffect, useState } from 'react';
import { ApiError } from '../../api/apiError';
import { useSkillGaps, workflowsApi, type ClassPreparation, type MentorNote, type StaffInterview } from '../../api/workflowsApi';
import { Button, Card, Input } from '../ui';

export function SkillGapPanel() {
  const gaps = useSkillGaps();
  if (gaps.isPending) return <p className="text-sm text-muted-foreground">Loading skill gaps…</p>;
  if (gaps.isError) return <p className="text-sm text-destructive">Skill gaps could not be loaded.</p>;
  const rows = gaps.data?.gaps ?? [];
  return (
    <Card className="p-4">
      <h2 className="font-semibold">Skills the batch is missing</h2>
      <p className="mb-3 text-sm text-muted-foreground">{gaps.data?.reports ?? 0} interview reports across {gaps.data?.students ?? 0} students.</p>
      {rows.length === 0 ? <p className="text-sm text-muted-foreground">No skill-gap reports yet. They appear after students finish a mock interview.</p> : (
        <ul className="space-y-1 text-sm">
          {rows.map((row) => <li key={row.skill} className="flex justify-between"><span>{row.skill}</span><span>{row.students} students</span></li>)}
        </ul>
      )}
    </Card>
  );
}

export function FacultyInsight() {
  return (
    <div className="space-y-4">
      <SkillGapPanel />
      <ClassPreparationPanel />
    </div>
  );
}

export function ClassPreparationPanel() {
  const [classes, setClasses] = useState<{ id: number; name: string }[]>([]);
  const [classId, setClassId] = useState<number | null>(null);
  const [report, setReport] = useState<ClassPreparation | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    workflowsApi.classes().then((response) => {
      const rows = response.data ?? [];
      setClasses(rows);
      if (rows[0]) setClassId(rows[0].id);
    }).catch(() => setError('Classes could not be loaded.'));
  }, []);

  useEffect(() => {
    if (classId == null) return;
    workflowsApi.preparation(classId).then((response) => setReport(response.data)).catch((caught: unknown) => {
      setError(caught instanceof ApiError ? caught.message : 'Preparation could not be loaded.');
    });
  }, [classId]);

  return (
    <Card className="space-y-3 p-4">
      <h2 className="font-semibold">Class preparation</h2>
      <select className="h-10 rounded-xl border border-slate-200 px-3 text-sm" value={classId ?? ''} onChange={(e) => setClassId(Number(e.target.value))} aria-label="Class">
        {classes.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
      </select>
      {error ? <p className="text-sm text-destructive">{error}</p> : null}
      <ul className="space-y-1 text-sm">
        {report?.students.map((student) => (
          <li key={student.id} className="flex flex-wrap justify-between gap-2">
            <span>{student.name}</span>
            <span className="text-muted-foreground">Interview {student.interviewScore ?? '—'} · Resume {student.resumeStatus ?? 'none'} · Readiness {student.readiness ?? '—'}</span>
          </li>
        ))}
      </ul>
    </Card>
  );
}

export function StaffStudentCareer({ studentId }: { studentId: number }) {
  const [interviews, setInterviews] = useState<StaffInterview[]>([]);
  const [notes, setNotes] = useState<MentorNote[]>([]);
  const [body, setBody] = useState('');
  const [followUp, setFollowUp] = useState('');
  const [review, setReview] = useState<Record<number, string>>({});
  const [message, setMessage] = useState<string | null>(null);

  const load = () => {
    workflowsApi.interviews(studentId).then((response) => setInterviews(Array.isArray(response.data) ? response.data : [])).catch(() => undefined);
    workflowsApi.notes(studentId).then((response) => setNotes(Array.isArray(response.data) ? response.data : [])).catch(() => undefined);
  };

  useEffect(load, [studentId]);

  const saveReview = async (id: number, status: 'accepted' | 'flagged') => {
    try {
      await workflowsApi.reviewInterview(id, { status, notes: review[id] || '' });
      setMessage('Review saved.');
      load();
    } catch (error) {
      setMessage(error instanceof ApiError ? error.message : 'The review could not be saved.');
    }
  };

  const addNote = async () => {
    try {
      const response = await workflowsApi.addNote(studentId, { body, followUpOn: followUp || undefined });
      setNotes(response.data);
      setBody('');
      setFollowUp('');
    } catch (error) {
      setMessage(error instanceof ApiError ? error.message : 'The note could not be saved.');
    }
  };

  return (
    <div className="space-y-4">
      <section>
        <h3 className="mb-2 font-semibold">Interview reports</h3>
        {interviews.length === 0 ? <p className="text-sm text-muted-foreground">No mock interviews yet.</p> : interviews.map((interview) => (
          <div key={interview.id} className="mb-3 rounded-lg border border-border p-3 text-sm">
            <p className="font-medium">{interview.targetRole} · {interview.evaluation?.overallScore ?? 'not scored'}</p>
            {interview.evaluation?.review ? <p className="text-muted-foreground">Reviewed ({interview.evaluation.review.status}): {interview.evaluation.review.notes}</p> : null}
            <textarea className="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2" rows={2} placeholder="Review notes" value={review[interview.id] ?? ''} onChange={(e) => setReview({ ...review, [interview.id]: e.target.value })} />
            <div className="mt-2 flex gap-2">
              <Button type="button" size="sm" onClick={() => saveReview(interview.id, 'accepted')} disabled={!review[interview.id]?.trim()}>Accept</Button>
              <Button type="button" size="sm" variant="outline" onClick={() => saveReview(interview.id, 'flagged')} disabled={!review[interview.id]?.trim()}>Flag</Button>
            </div>
          </div>
        ))}
      </section>
      <section>
        <h3 className="mb-2 font-semibold">Mentor notes</h3>
        <ul className="mb-2 space-y-1 text-sm">
          {notes.map((note) => <li key={note.id}>{note.body}{note.followUpOn ? ` · follow up ${note.followUpOn}` : ''} <span className="text-muted-foreground">({note.author})</span></li>)}
        </ul>
        <textarea className="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" rows={2} placeholder="Guidance for this student" value={body} onChange={(e) => setBody(e.target.value)} />
        <div className="mt-2 flex gap-2">
          <Input type="date" value={followUp} onChange={(e) => setFollowUp(e.target.value)} className="max-w-[160px]" aria-label="Follow up on" />
          <Button type="button" size="sm" onClick={addNote} disabled={!body.trim()}>Add note</Button>
        </div>
      </section>
      {message ? <p className="text-sm text-muted-foreground">{message}</p> : null}
    </div>
  );
}
