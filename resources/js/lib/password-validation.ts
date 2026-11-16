export interface PasswordValues {
    current_password: string;
    password: string;
    password_confirmation: string;
}

export type PasswordField = keyof PasswordValues;
export type PasswordErrors = Partial<Record<PasswordField, string>>;

export function passwordRequirements(password: string, currentPassword?: string) {
    const requirements = [
        { key: 'length', label: 'At least 8 characters', met: Array.from(password).length >= 8 },
        { key: 'uppercase', label: 'At least one uppercase letter', met: /\p{Lu}/u.test(password) },
        { key: 'lowercase', label: 'At least one lowercase letter', met: /\p{Ll}/u.test(password) },
        { key: 'number', label: 'At least one number', met: /\p{N}/u.test(password) },
    ];

    if (currentPassword !== undefined) {
        requirements.push({ key: 'different', label: 'Different from your current password', met: password.length > 0 && password !== currentPassword });
    }

    return requirements;
}

export function validatePassword(values: PasswordValues, requireCurrentPassword = false): PasswordErrors {
    const errors: PasswordErrors = {};
    const requirements = passwordRequirements(values.password, requireCurrentPassword ? values.current_password : undefined);

    if (requireCurrentPassword && !values.current_password) {
        errors.current_password = 'Enter your current password.';
    }

    if (!values.password) {
        errors.password = 'Enter a new password.';
    } else if (requirements.some(requirement => !requirement.met)) {
        errors.password = 'Your new password must meet all the requirements below.';
    }

    if (!values.password_confirmation) {
        errors.password_confirmation = 'Confirm your new password.';
    } else if (values.password_confirmation !== values.password) {
        errors.password_confirmation = 'Passwords do not match.';
    }

    return errors;
}
