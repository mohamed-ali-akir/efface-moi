import { isAxiosError } from 'axios'
import type { Invitation, User } from '../types/api'
import { api, ensureCsrfCookie } from './client'

export interface LoginInput {
  email: string
  password: string
}

export interface RegisterInput {
  first_name: string
  last_name: string
  email: string
  password: string
  password_confirmation: string
}

/** Utilisateur connecté, ou null si personne ne l'est (HTTP 401). */
export async function fetchUser(): Promise<User | null> {
  try {
    const { data } = await api.get<User>('/user')
    return data
  } catch (error) {
    if (isAxiosError(error) && error.response?.status === 401) {
      return null
    }
    throw error
  }
}

export async function login(input: LoginInput): Promise<User> {
  await ensureCsrfCookie()
  const { data } = await api.post<User>('/login', input)
  return data
}

/** Mode démo : connexion au compte fictif partagé, sans mot de passe (POST /api/demo). */
export async function enterDemo(): Promise<User> {
  await ensureCsrfCookie()
  const { data } = await api.post<User>('/demo')
  return data
}

/**
 * Même réponse que l'adresse soit libre ou déjà prise (pas d'énumération des comptes) : aucune session n'est
 * ouverte, on se connecte après avoir confirmé son adresse.
 */
export async function register(input: RegisterInput): Promise<{ message: string }> {
  await ensureCsrfCookie()
  const { data } = await api.post<{ message: string }>('/register', input)
  return data
}

export async function logout(): Promise<void> {
  await api.post('/logout')
}

export async function resendVerificationEmail(): Promise<void> {
  await api.post('/email/verification-notification')
}

export interface ResetPasswordInput {
  token: string
  email: string
  password: string
  password_confirmation: string
}

/** Demande l'envoi du lien. La réponse est la même que l'adresse ait un compte ou non. */
export async function forgotPassword(email: string): Promise<string> {
  await ensureCsrfCookie()
  const { data } = await api.post<{ message: string }>('/forgot-password', { email })
  return data.message
}

export async function resetPassword(input: ResetPasswordInput): Promise<string> {
  await ensureCsrfCookie()
  const { data } = await api.post<{ message: string }>('/reset-password', input)
  return data.message
}

export type AcceptInvitationInput = Omit<RegisterInput, 'email'>

/** Invitation encore valable pour ce jeton (404 : inconnue ou utilisée ; 410 : expirée). */
export async function fetchInvitation(token: string): Promise<Invitation> {
  const { data } = await api.get<Invitation>(`/invitations/${encodeURIComponent(token)}`)
  return data
}

/** Crée le compte invité et ouvre sa session. */
export async function acceptInvitation(token: string, input: AcceptInvitationInput): Promise<User> {
  await ensureCsrfCookie()
  const { data } = await api.post<User>(`/invitations/${encodeURIComponent(token)}/accept`, input)
  return data
}
