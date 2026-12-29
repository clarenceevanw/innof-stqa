export type EvaluationQuestionType = 'text' | 'multiple_choice' | 'rating' | 'header';

export interface EvaluationQuestion {
  id: string;
  event_id: string;
  question_text: string;
  type: EvaluationQuestionType;
  options: string[] | null;
  is_required: boolean;
  sort_order: number;
  page_number: number;
  header_title: string | null;
  header_description: string | null;
  created_at: string;
  updated_at: string;
}

export interface EvaluationQuestionPayload {
  question_text?: string;
  type: EvaluationQuestionType;
  options?: string[] | null;
  is_required: boolean;
  page_number?: number;
  header_title?: string | null;
  header_description?: string | null;
}

export interface EvaluationResponseAnswer {
  question_text: string;
  type: EvaluationQuestionType;
  value: string | null;
}

export interface EvaluationResponseRow {
  id: string;
  submitted_at: string;
  registration_id: string;
  user: {
    name: string | null;
    email: string | null;
    nrp: string | null;
  };
  answers: Record<string, EvaluationResponseAnswer>;
}

export interface EvaluationQuestionSummary {
  question_id: string;
  question_text: string;
  type: EvaluationQuestionType;
  stats: {
    count: number;
    average: number | null;
    distribution: Record<string, number>;
  };
}

export interface EvaluationResponsesPayload {
  event: {
    id: string;
    title: string;
  };
  questions: EvaluationQuestion[];
  summary: EvaluationQuestionSummary[];
  responses: EvaluationResponseRow[];
}
