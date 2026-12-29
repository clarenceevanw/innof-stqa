import { fetchClient } from '@/lib/fetch-client';
import { ApiResponse } from '@/types/api';
import {
  EvaluationQuestion,
  EvaluationQuestionPayload,
  EvaluationResponsesPayload,
} from '@/types/evaluation';
import { rethrowClientError } from './client-helpers';

export const evaluationQuestionClientService = {
  getQuestions: async (eventId: string): Promise<EvaluationQuestion[]> => {
    try {
      const res = await fetchClient<ApiResponse<EvaluationQuestion[]>>(
        `/api/admin/events/${eventId}/evaluation-questions`,
        { method: 'GET' }
      );
      return res.data || [];
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  createQuestion: async (
    eventId: string,
    payload: EvaluationQuestionPayload
  ): Promise<{ message: string; data: EvaluationQuestion }> => {
    try {
      const res = await fetchClient<ApiResponse<EvaluationQuestion>>(
        `/api/admin/events/${eventId}/evaluation-questions`,
        {
          method: 'POST',
          body: JSON.stringify(payload),
        }
      );
      return {
        message: res.message || 'Question created successfully',
        data: res.data!,
      };
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  updateQuestion: async (
    eventId: string,
    questionId: string,
    payload: EvaluationQuestionPayload
  ): Promise<{ message: string; data: EvaluationQuestion }> => {
    try {
      const res = await fetchClient<ApiResponse<EvaluationQuestion>>(
        `/api/admin/events/${eventId}/evaluation-questions/${questionId}`,
        {
          method: 'PUT',
          body: JSON.stringify(payload),
        }
      );
      return {
        message: res.message || 'Question updated successfully',
        data: res.data!,
      };
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  deleteQuestion: async (eventId: string, questionId: string): Promise<string> => {
    try {
      const res = await fetchClient<ApiResponse>(
        `/api/admin/events/${eventId}/evaluation-questions/${questionId}`,
        { method: 'DELETE' }
      );
      return res.message || 'Question deleted successfully';
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  reorderQuestions: async (
    eventId: string,
    questionIds: string[]
  ): Promise<{ message: string; data: EvaluationQuestion[] }> => {
    try {
      const res = await fetchClient<ApiResponse<EvaluationQuestion[]>>(
        `/api/admin/events/${eventId}/evaluation-questions/reorder`,
        {
          method: 'PATCH',
          body: JSON.stringify({ question_ids: questionIds }),
        }
      );
      return {
        message: res.message || 'Question order updated successfully',
        data: res.data || [],
      };
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  importQuestions: async (
    targetEventId: string,
    sourceEventId: string
  ): Promise<{ message: string; data: EvaluationQuestion[] }> => {
    try {
      const res = await fetchClient<ApiResponse<EvaluationQuestion[]>>(
        `/api/admin/events/${targetEventId}/evaluation-questions/import`,
        {
          method: 'POST',
          body: JSON.stringify({ source_event_id: sourceEventId }),
        }
      );
      return {
        message: res.message || 'Questions imported successfully',
        data: res.data || [],
      };
    } catch (error) {
      return rethrowClientError(error);
    }
  },

  getResponses: async (eventId: string): Promise<EvaluationResponsesPayload> => {
    try {
      const res = await fetchClient<ApiResponse<EvaluationResponsesPayload>>(
        `/api/admin/events/${eventId}/evaluation-responses`,
        { method: 'GET' }
      );
      return res.data as EvaluationResponsesPayload;
    } catch (error) {
      return rethrowClientError(error);
    }
  },
};
