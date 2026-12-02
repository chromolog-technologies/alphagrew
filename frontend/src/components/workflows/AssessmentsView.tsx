/** Question bank for staff, and the tests students sit. Scores feed placement shortlists. */
import { useEffect, useState } from 'react';
import { ApiError } from '../../api/apiError';
import { useAssessments, workflowsApi, type AssessmentQuestion } from '../../api/workflowsApi';
import { Alert, AlertDescription, Button, Card, Input } from '../ui';

export function AssessmentsView({ mode }: { mode: 'student' | 'staff' }) {
  const list = useAssessments();
  const [openId, setOpenId] = useState<number | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  return (
    <div className="space-y-4">
      <div>
        <h1 className="text-xl font-semibold">Assessments</h1>
        <p className="text-sm text-muted-foreground">
          {mode === 'staff'
            ? 'Write aptitude and technical questions, publish a test, and link it to a job so the score appears on the shortlist.'
            : 'Sit a published test. Your score is saved and, when the test belongs to a job, shown to the placement office.'}
        </p>
      </div>
      {notice ? <Alert><AlertDescription>{notice}</AlertDescription></Alert> : null}
      {mode === 'staff' ? <QuestionForm onCreated={(text) => { setNotice(text); list.refetch(); }} /> : null}
      {list.isPending ? <p className="text-sm text-muted-foreground">Loading assessments…</p> : null}
      <div className="grid gap-3">
        {(list.data ?? []).map((assessment) => (
          <Card key={assessment.id} className="p-4">
            <div className="flex items-start justify-between gap-3">
              <div>
                <h2 className="font-semibold">{assessment.title}</h2>
                <p className="text-sm text-muted-foreground">{assessment.kind} · {assessment.questionCount} questions · {assessment.status}{assessment.job ? ` · ${assessment.job.title ?? 'job'}` : ''}</p>
                {assessment.attempt ? <p className="mt-1 text-sm">Your score: {assessment.attempt.percent}% {assessment.attempt.passed ? '(passed)' : '(below the pass mark)'}</p> : null}
              </div>
              <Button type="button" size="sm" variant="outline" onClick={() => setOpenId(openId === assessment.id ? null : assessment.id)}>
                {mode === 'student' && !assessment.attempt ? 'Start' : 'Open'}
              </Button>
            </div>
            {openId === assessment.id ? <Paper id={assessment.id} canSubmit={mode === 'student' && !assessment.attempt} onDone={(text) => { setNotice(text); setOpenId(null); list.refetch(); }} /> : null}
          </Card>
        ))}
      </div>
    </div>
  );
}

function QuestionForm({ onCreated }: { onCreated: (text: string) => void }) {
  const [kind, setKind] = useState<'aptitude' | 'technical'>('technical');
  const [prompt, setPrompt] = useState('');
  const [options, setOptions] = useState(['', '', '', '']);
  const [correctIndex, setCorrectIndex] = useState(0);
  const [skill, setSkill] = useState('');
  const [picked, setPicked] = useState<number[]>([]);
  const [questions, setQuestions] = useState<AssessmentQuestion[]>([]);
  const [title, setTitle] = useState('');
  const [jobId, setJobId] = useState('');
  const [error, setError] = useState<string | null>(null);

  const load = () => workflowsApi.questions().then((response) => setQuestions(response.data)).catch(() => undefined);

  const add = async () => {
    setError(null);
    try {
      await workflowsApi.createQuestion({ kind, prompt, options, correctIndex, skill: skill || undefined });
      setPrompt('');
      onCreated('Question added to the bank.');
      await load();
    } catch (caught) {
      setError(caught instanceof ApiError ? caught.message : 'The question could not be saved.');
    }
  };

  const publish = async () => {
    setError(null);
    try {
      await workflowsApi.createAssessment({
        title,
        kind,
        questionIds: picked,
        publish: true,
        jobPostingId: jobId ? Number(jobId) : undefined,
      });
      setTitle('');
      setPicked([]);
      onCreated('Assessment published.');
    } catch (caught) {
      setError(caught instanceof ApiError ? caught.message : 'The assessment could not be published.');
    }
  };

  return (
    <Card className="space-y-3 p-4">
      <h2 className="font-semibold">New question</h2>
      <div className="flex gap-2">
        <Button type="button" size="sm" variant={kind === 'technical' ? 'default' : 'outline'} onClick={() => setKind('technical')}>Technical</Button>
        <Button type="button" size="sm" variant={kind === 'aptitude' ? 'default' : 'outline'} onClick={() => setKind('aptitude')}>Aptitude</Button>
      </div>
      <textarea className="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" rows={3} placeholder="Question" value={prompt} onChange={(e) => setPrompt(e.target.value)} />
      {options.map((option, index) => (
        <label key={index} className="flex items-center gap-2 text-sm">
          <input type="radio" name="correct" checked={correctIndex === index} onChange={() => setCorrectIndex(index)} />
          <Input value={option} placeholder={`Option ${index + 1}`} onChange={(e) => setOptions(options.map((value, i) => i === index ? e.target.value : value))} />
        </label>
      ))}
      <Input placeholder="Skill this question proves (optional)" value={skill} onChange={(e) => setSkill(e.target.value)} />
      <Button type="button" onClick={add} disabled={!prompt.trim() || options.some((option) => !option.trim())}>Add to bank</Button>
      <div className="border-t border-border pt-3">
        <Button type="button" variant="outline" size="sm" onClick={load}>Load question bank</Button>
        <ul className="mt-2 space-y-1 text-sm">
          {questions.filter((question) => question.kind === kind).map((question) => (
            <li key={question.id}>
              <label className="flex items-start gap-2">
                <input type="checkbox" checked={picked.includes(question.id)} onChange={() => setPicked(picked.includes(question.id) ? picked.filter((id) => id !== question.id) : [...picked, question.id])} />
                <span>{question.prompt}</span>
              </label>
            </li>
          ))}
        </ul>
        <div className="mt-3 flex flex-wrap gap-2">
          <Input placeholder="Assessment title" value={title} onChange={(e) => setTitle(e.target.value)} className="max-w-xs" />
          <Input placeholder="Job id (optional)" value={jobId} onChange={(e) => setJobId(e.target.value)} className="max-w-[140px]" />
          <Button type="button" onClick={publish} disabled={!title.trim() || picked.length === 0}>Publish test</Button>
        </div>
      </div>
      {error ? <p className="text-sm text-destructive">{error}</p> : null}
    </Card>
  );
}

function Paper({ id, canSubmit, onDone }: { id: number; canSubmit: boolean; onDone: (text: string) => void }) {
  const [questions, setQuestions] = useState<AssessmentQuestion[]>([]);
  const [answers, setAnswers] = useState<Record<string, number>>({});
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    workflowsApi.assessment(id).then((response) => setQuestions(response.data.questions)).catch((caught: unknown) => {
      setError(caught instanceof ApiError ? caught.message : 'The paper could not be loaded.');
    });
  }, [id]);

  const submit = async () => {
    try {
      const response = await workflowsApi.submitAssessment(id, answers);
      onDone(`Submitted. Score ${response.data.percent}%.`);
    } catch (caught) {
      setError(caught instanceof ApiError ? caught.message : 'The paper could not be submitted.');
    }
  };

  return (
    <div className="mt-4 space-y-3 border-t border-border pt-3">
      {questions.map((question) => (
        <fieldset key={question.id} className="space-y-1">
          <legend className="text-sm font-medium">{question.prompt}</legend>
          {question.options.map((option, index) => (
            <label key={option} className="flex items-center gap-2 text-sm">
              <input type="radio" name={`q-${question.id}`} disabled={!canSubmit} checked={answers[String(question.id)] === index} onChange={() => setAnswers({ ...answers, [String(question.id)]: index })} />
              {option}
              {question.correctIndex === index ? <span className="text-xs text-success">Correct</span> : null}
            </label>
          ))}
        </fieldset>
      ))}
      {canSubmit ? <Button type="button" onClick={submit}>Submit answers</Button> : null}
      {error ? <p className="text-sm text-destructive">{error}</p> : null}
    </div>
  );
}
