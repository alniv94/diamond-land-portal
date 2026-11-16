import { useId } from 'react';
import { CheckCircle2, Circle } from 'lucide-react';
import { Input } from '@/components/ui/input';
import { passwordRequirements, type PasswordErrors, type PasswordField, type PasswordValues } from '@/lib/password-validation';

interface Props {
    values: PasswordValues;
    errors: PasswordErrors;
    onChange: (field: PasswordField, value: string) => void;
    requireCurrentPassword?: boolean;
    autoFocus?: boolean;
}

export function PasswordFields({ values, errors, onChange, requireCurrentPassword = false, autoFocus = false }: Props) {
    const id = useId();
    const requirements = passwordRequirements(values.password, requireCurrentPassword ? values.current_password : undefined);
    const passwordInvalid = Boolean(errors.password) || (values.password.length > 0 && requirements.some(requirement => !requirement.met));
    const confirmationStarted = values.password_confirmation.length > 0;
    const passwordsMatch = values.password === values.password_confirmation;

    return <>
        {requireCurrentPassword && <label htmlFor={id + '-current'}>
            Current password
            <Input id={id + '-current'} type="password" autoComplete="current-password" autoFocus={autoFocus} required
                value={values.current_password} onChange={event => onChange('current_password', event.target.value)}
                aria-invalid={Boolean(errors.current_password)} />
        </label>}
        <label htmlFor={id + '-new'}>
            New password
            <Input id={id + '-new'} type="password" autoComplete="new-password" required
                value={values.password} onChange={event => onChange('password', event.target.value)}
                aria-invalid={passwordInvalid} aria-describedby={id + '-requirements'} />
        </label>
        <ul id={id + '-requirements'} className="password-requirements" aria-label="Password requirements">
            {requirements.map(requirement => <li key={requirement.key} className={requirement.met ? 'is-met' : undefined}>
                {requirement.met ? <CheckCircle2 size={14} aria-hidden="true" /> : <Circle size={14} aria-hidden="true" />}
                <span><span className="sr-only">{requirement.met ? 'Met: ' : 'Required: '}</span>{requirement.label}</span>
            </li>)}
        </ul>
        <label htmlFor={id + '-confirmation'}>
            Confirm password
            <Input id={id + '-confirmation'} type="password" autoComplete="new-password" required
                value={values.password_confirmation} onChange={event => onChange('password_confirmation', event.target.value)}
                aria-invalid={Boolean(errors.password_confirmation) || (confirmationStarted && !passwordsMatch)}
                aria-describedby={confirmationStarted ? id + '-confirmation-status' : undefined} />
            {confirmationStarted && <small id={id + '-confirmation-status'} role="status"
                className={'password-feedback ' + (passwordsMatch ? 'is-valid' : 'is-invalid')}>
                {passwordsMatch ? 'Passwords match.' : 'Passwords do not match.'}
            </small>}
        </label>
    </>;
}
