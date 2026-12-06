import { z } from 'zod';

/*
 * The strength half of Laravel's `Password::defaults()`, which is only
 * configured in production (see AppServiceProvider). `uncompromised` stays
 * server-side: it is a dictionary lookup against a third-party breach list, so
 * there is nothing to mirror here.
 *
 * One message per rule, so a password that misses several of them says so once
 * each rather than as one long sentence.
 */
export const passwordStrength = z
    .string()
    .min(12, { error: 'Use at least 12 characters' })
    .regex(/[a-z]/, {
        error: 'Include an uppercase and a lowercase letter',
    })
    .regex(/[A-Z]/, {
        error: 'Include an uppercase and a lowercase letter',
    })
    .regex(/[0-9]/, { error: 'Include a number' })
    .regex(/[^A-Za-z0-9]/, { error: 'Include a symbol' });

/** The line under a new password, word for word on every page that asks for one. */
export const PASSWORD_RULES_HINT =
    'Use 12+ characters, mixed case, a number and a symbol.';

export const PASSWORD_MISMATCH = "Passwords don't match";

/**
 * How the hints under a new password read as it is typed. `rules` is `idle`
 * until something is typed, then `unmet` (red) or `met` (green). `match` is
 * `idle` until the confirmation is typed, then `mismatch` (red) or `match`.
 */
export type PasswordHintState = {
    rules: 'idle' | 'unmet' | 'met';
    match: 'idle' | 'mismatch' | 'match';
};

export function passwordHintState(
    password: string,
    confirmation: string,
): PasswordHintState {
    const typed = password.trim();

    return {
        rules:
            typed === ''
                ? 'idle'
                : passwordStrength.safeParse(typed).success
                  ? 'met'
                  : 'unmet',
        match:
            confirmation === ''
                ? 'idle'
                : confirmation === password
                  ? 'match'
                  : 'mismatch',
    };
}

/**
 * The one hint line under a new password: the rules, grey until something is
 * typed, then red or green; once the rules are met (or nothing is typed yet),
 * "Passwords don't match" in red while the confirmation differs. The mismatch
 * is left out when `confirmationRefused`, as the confirmation field already
 * says so.
 */
export function passwordHint(
    password: string,
    confirmation: string,
    confirmationRefused = false,
): { message: string; tone: PasswordHintState['rules'] } {
    const { rules, match } = passwordHintState(password, confirmation);

    if (rules !== 'unmet' && match === 'mismatch' && !confirmationRefused) {
        return { message: PASSWORD_MISMATCH, tone: 'unmet' };
    }

    return { message: PASSWORD_RULES_HINT, tone: rules };
}
