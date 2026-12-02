/** Resume review, assessments, seating, mentor notes and career insight. */
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { http } from './http';

export interface ParsedResume {
  education: unknown[];
  skills: { name?: string }[];
  experience: unknown[];
  projects: unknown[];
}

export interface ResumeComparison {
  score: number;
  matched: string[];
  missing: string[];
  jobTitle: string | null;
}

export interface AssessmentQuestion {
  id: number;
  kind: 'aptitude' | 'technical';
  prompt: string;
  options: string[];
  skill: string | null;
  marks: number;
  correctIndex: number | null;
}

export interface AssessmentSummary {
  id: number;
  title: string;
  kind: 'aptitude' | 'technical';
  status: string;
  durationMinutes: number;
  passPercent: number;
  questionCount: number;
  job: { id: number; title: string | null } | null;
  attempt: { percent: number; passed: boolean; submittedAt: string } | null;
}

export interface ShortlistRow {
  studentId: number;
  name: string;
  registrationNumber: string;
  departmentCode: string;
  assessment: string;
  percent: number;
  passed: boolean;
  applicationStatus: string | null;
  applicationId: number | null;
}

export interface SkillGapRollup {
  department: { code: string; name: string };
  reports: number;
  students: number;
  gaps: { skill: string; students: number }[];
}

export interface ClassPreparation {
  class: { id: number; name: string; code: string };
  students: {
    id: number;
    name: string;
    registrationNumber: string;
    interviewScore: number | null;
    interviewReview: string | null;
    resumeStatus: string | null;
    readiness: number | null;
  }[];
}

export interface StaffInterview {
  id: number;
  targetRole: string;
  mode: string;
  status: string;
  evaluation: {
    overallScore: number;
    strengths: string[];
    weaknesses: string[];
    review: { status: string; notes: string; reviewedAt: string } | null;
  } | null;
}

export interface MentorNote {
  id: number;
  body: string;
  followUpOn: string | null;
  author: string | null;
  createdAt: string;
}

export interface SeatingPlan {
  examId: number;
  seated: number;
  halls: { id: number; name: string; location: string | null; seats: { seat: string; name: string; registrationNumber: string }[] }[];
}

export const workflowsApi = {
  resume: (id: number) => http.get<{ data: { parsedData: ParsedResume | null; correctedAt: string | null; status: string } }>(`/students/me/resumes/${id}`),
  correctResume: (id: number, parsed: ParsedResume) => http.put<{ data: { parsedData: ParsedResume } }>(`/students/me/resumes/${id}/parsed`, parsed),
  compareResume: (id: number, body: { jobPostingId?: number; jobDescription?: string }) =>
    http.post<{ data: ResumeComparison }>(`/students/me/resumes/${id}/compare`, body),
  questions: () => http.get<{ data: AssessmentQuestion[] }>('/assessment-questions'),
  createQuestion: (body: { kind: string; prompt: string; options: string[]; correctIndex: number; skill?: string }) =>
    http.post<{ data: AssessmentQuestion }>('/assessment-questions', body),
  assessments: () => http.get<{ data: AssessmentSummary[] }>('/assessments'),
  assessment: (id: number) => http.get<{ data: AssessmentSummary & { questions: AssessmentQuestion[] } }>(`/assessments/${id}`),
  createAssessment: (body: { title: string; kind: string; questionIds: number[]; jobPostingId?: number; publish?: boolean }) =>
    http.post<{ data: AssessmentSummary }>('/assessments', body),
  submitAssessment: (id: number, answers: Record<string, number>) =>
    http.post<{ data: { percent: number; passed: boolean } }>(`/assessments/${id}/submit`, { answers }),
  shortlist: (jobId: number) => http.get<{ data: ShortlistRow[] }>(`/placement/jobs/${jobId}/shortlist`),
  skillGaps: () => http.get<{ data: SkillGapRollup }>('/department-portal/skill-gaps'),
  preparation: (classId: number) => http.get<{ data: ClassPreparation }>(`/classes/${classId}/preparation`),
  classes: () => http.get<{ data: { id: number; name: string; code: string }[] }>('/classes'),
  interviews: (studentId: number) => http.get<{ data: StaffInterview[] }>(`/students/${studentId}/interviews`),
  reviewInterview: (id: number, body: { status: 'accepted' | 'flagged'; notes: string }) =>
    http.post(`/interviews/${id}/review`, body),
  notes: (studentId: number) => http.get<{ data: MentorNote[] }>(`/students/${studentId}/mentor-notes`),
  addNote: (studentId: number, body: { body: string; followUpOn?: string }) =>
    http.post<{ data: MentorNote[] }>(`/students/${studentId}/mentor-notes`, body),
  halls: () => http.get<{ data: { id: number; name: string; capacity: number; location: string | null }[] }>('/exam-halls'),
  seating: (examId: number) => http.get<{ data: SeatingPlan }>(`/exams/${examId}/seating`),
  allocateSeating: (examId: number, halls: { name: string; capacity: number; location?: string }[]) =>
    http.post<{ data: SeatingPlan }>(`/exams/${examId}/seating`, { halls }),
  mySeat: (examId: number) => http.get<{ data: { hall: string; location: string | null; seat: string } | null }>(`/students/me/exams/${examId}/seat`),
};

export const useAssessments = () => useQuery({ queryKey: ['assessments'], queryFn: () => workflowsApi.assessments().then((r) => r.data) });
export const useSkillGaps = () => useQuery({ queryKey: ['skill-gaps'], queryFn: () => workflowsApi.skillGaps().then((r) => r.data) });

export function useWorkflowMutation<T>(fn: (value: T) => Promise<unknown>, key: string[] = ['assessments']) {
  const client = useQueryClient();
  return useMutation({ mutationFn: fn, onSuccess: () => client.invalidateQueries({ queryKey: key }) });
}
