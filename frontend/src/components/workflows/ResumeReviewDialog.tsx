/** Review and correct parsed resume sections, then compare them with a job description. */
import { useEffect, useState } from 'react';
import { ApiError } from '../../api/apiError';
import { workflowsApi, type ParsedResume, type ResumeComparison } from '../../api/workflowsApi';
import { Button, Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '../ui';

const area = 'mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm';

function lines(items: unknown[] | undefined): string {
  return (items ?? [])
    .map((item) => (typeof item === 'string' ? item : typeof item === 'object' && item && 'name' in item ? String((item as { name?: string }).name ?? '') : JSON.stringify(item)))
    .filter(Boolean)
    .join('\n');
}

function skillsFromLines(text: string): { name: string }[] {
  return text.split('\n').map((line) => line.trim()).filter(Boolean).map((name) => ({ name }));
}

export function ResumeReviewDialog({ resumeId, open, onClose }: { resumeId: number | null; open: boolean; onClose: () => void }) {
  const [skills, setSkills] = useState('');
  const [education, setEducation] = useState('');
  const [experience, setExperience] = useState('');
  const [projects, setProjects] = useState('');
  const [description, setDescription] = useState('');
  const [comparison, setComparison] = useState<ResumeComparison | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (!open || resumeId == null) return;
    setComparison(null);
    setMessage(null);
    workflowsApi.resume(resumeId).then((response) => {
      const parsed = response.data.parsedData;
      setSkills(lines(parsed?.skills));
      setEducation(lines(parsed?.education));
      setExperience(lines(parsed?.experience));
      setProjects(lines(parsed?.projects));
    }).catch((error: unknown) => setMessage(error instanceof ApiError ? error.message : 'The parsed resume could not be loaded.'));
  }, [open, resumeId]);

  const save = async () => {
    if (resumeId == null) return;
    setBusy(true);
    setMessage(null);
    const parsed: ParsedResume = {
      skills: skillsFromLines(skills),
      education: education.split('\n').map((line) => line.trim()).filter(Boolean),
      experience: experience.split('\n').map((line) => line.trim()).filter(Boolean),
      projects: projects.split('\n').map((line) => line.trim()).filter(Boolean),
    };
    try {
      await workflowsApi.correctResume(resumeId, parsed);
      setMessage('Corrections saved. New skills were added to the profile.');
    } catch (error) {
      setMessage(error instanceof ApiError ? error.message : 'The corrections could not be saved.');
    } finally {
      setBusy(false);
    }
  };

  const compare = async () => {
    if (resumeId == null) return;
    setBusy(true);
    setMessage(null);
    try {
      const response = await workflowsApi.compareResume(resumeId, { jobDescription: description });
      setComparison(response.data);
    } catch (error) {
      setMessage(error instanceof ApiError ? error.message : 'The comparison could not be run.');
    } finally {
      setBusy(false);
    }
  };

  return (
    <Dialog open={open} onOpenChange={(next) => { if (!next) onClose(); }}>
      <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-xl">
        <DialogHeader>
          <DialogTitle>Review parsed resume</DialogTitle>
          <DialogDescription>Correct what was read from the file, then compare it with a job description.</DialogDescription>
        </DialogHeader>
        <label className="block text-sm font-medium">Skills, one per line<textarea className={area} value={skills} onChange={(e) => setSkills(e.target.value)} rows={4} /></label>
        <label className="block text-sm font-medium">Education<textarea className={area} value={education} onChange={(e) => setEducation(e.target.value)} rows={3} /></label>
        <label className="block text-sm font-medium">Experience<textarea className={area} value={experience} onChange={(e) => setExperience(e.target.value)} rows={3} /></label>
        <label className="block text-sm font-medium">Projects<textarea className={area} value={projects} onChange={(e) => setProjects(e.target.value)} rows={3} /></label>
        <Button type="button" onClick={save} disabled={busy}>Save corrections</Button>
        <label className="block text-sm font-medium">Job description
          <textarea className={area} value={description} onChange={(e) => setDescription(e.target.value)} rows={4} placeholder="Paste the role description to compare skills." />
        </label>
        <Button type="button" variant="outline" onClick={compare} disabled={busy || description.trim().length < 3}>Compare with this job</Button>
        {comparison ? (
          <div className="rounded-lg border border-border p-3 text-sm">
            <p className="font-semibold">Match {comparison.score}%</p>
            <p className="mt-1">In both: {comparison.matched.join(', ') || 'none'}</p>
            <p className="mt-1">Missing from the resume: {comparison.missing.slice(0, 12).join(', ') || 'none'}</p>
          </div>
        ) : null}
        {message ? <p className="text-sm text-muted-foreground">{message}</p> : null}
      </DialogContent>
    </Dialog>
  );
}
