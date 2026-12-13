import { FormEvent, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { createTeacher, getTeacherMe, linkTeacherMe } from '@/api/teachers';
import type { Teacher, TeacherInput } from '@/types';
import Button from '@/components/Button';
import PasswordInput from '@/components/PasswordInput';

const EMPTY: TeacherInput = {
    first_name: '',
    middle_name: '',
    surname: '',
    email: '',
    password: '',
    contact: '',
    designation: '',
    monthly_salary: 0,
};

type Mode = 'new' | 'self';

export default function AddTeacher() {
    const [form, setForm] = useState<TeacherInput>(EMPTY);
    const [errors, setErrors] = useState<Record<string, string[]>>({});
    const [generalError, setGeneralError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const [mode, setMode] = useState<Mode>('new');
    const [linkedTeacher, setLinkedTeacher] = useState<Teacher | null>(null);
    const [linkChecked, setLinkChecked] = useState(false);
    const [checkingLink, setCheckingLink] = useState(false);
    const navigate = useNavigate();

    useEffect(() => {
        if (mode !== 'self' || linkChecked) return;

        let cancelled = false;
        setCheckingLink(true);

        getTeacherMe()
            .then((res) => {
                if (!cancelled) setLinkedTeacher(res.data);
            })
            .catch((err: any) => {
                if (cancelled || err?.response?.status === 404) return;
                setGeneralError(
                    err?.response?.data?.message ??
                        "Couldn't check your Teacher profile. Please try again.",
                );
            })
            .finally(() => {
                if (cancelled) return;
                setLinkChecked(true);
                setCheckingLink(false);
            });

        return () => {
            cancelled = true;
        };
    }, [mode, linkChecked]);

    const update = (key: keyof TeacherInput, value: string | number) =>
        setForm((f) => ({ ...f, [key]: value }));

    const selectMode = (next: Mode) => {
        setMode(next);
        setErrors({});
        setGeneralError(null);
        setNotice(null);
    };

    const handleSubmit = async (e: FormEvent) => {
        e.preventDefault();
        setSaving(true);
        setErrors({});
        setGeneralError(null);
        setNotice(null);
        try {
            await createTeacher(form);
            navigate('/management/teachers');
        } catch (err: any) {
            const serverErrors = err?.response?.data?.errors;
            if (serverErrors) {
                setErrors(serverErrors);
            } else {
                setGeneralError(
                    err?.response?.data?.message ??
                        'Could not add the Teacher. Please try again.',
                );
            }
        } finally {
            setSaving(false);
        }
    };

    const handleSelfSubmit = async (e: FormEvent) => {
        e.preventDefault();
        setSaving(true);
        setErrors({});
        setGeneralError(null);
        setNotice(null);
        try {
            const res = await linkTeacherMe({
                first_name: form.first_name,
                middle_name: form.middle_name || null,
                surname: form.surname,
                contact: form.contact,
                designation: form.designation,
                monthly_salary: form.monthly_salary,
            });

            setLinkedTeacher(res.data.teacher);
            setNotice(
                res.status === 201
                    ? 'Teacher profile linked to your Admin account. Your login details are unchanged.'
                    : res.data.message,
            );
        } catch (err: any) {
            const status = err?.response?.status;
            const data = err?.response?.data;

            if (status === 422) {
                setErrors(data?.errors ?? {});
            } else if (status === 409) {
                setGeneralError(
                    data?.message ??
                        'A Teacher profile already exists for this account.',
                );
            } else if (status === 403) {
                setGeneralError(
                    data?.message ??
                        'You are not allowed to register yourself as a Teacher.',
                );
            } else if (status === 401) {
                setGeneralError(
                    data?.message ??
                        'Your session has expired. Please sign in again.',
                );
            } else {
                setGeneralError(
                    data?.message ??
                        'Could not link your Teacher profile. Please try again.',
                );
            }
        } finally {
            setSaving(false);
        }
    };

    const fieldError = (key: string) => errors[key]?.[0];

    const teacherName = linkedTeacher
        ? [linkedTeacher.first_name, linkedTeacher.middle_name, linkedTeacher.surname]
              .filter(Boolean)
              .join(' ')
        : '';

    return (
        <div className="max-w-xl">
            <h1 className="text-2xl font-semibold text-ink2">Add Teacher</h1>
            <p className="mt-1 text-sm text-muted">
                {mode === 'new'
                    ? 'Recruit a new teacher into the system. They sign in with the email and password you enter.'
                    : 'Link a Teacher profile to your signed-in Admin account. Your email and password stay the same.'}
            </p>

            <div className="mt-4 flex flex-wrap gap-2">
                <Button
                    type="button"
                    size="sm"
                    variant={mode === 'new' ? 'primary' : 'secondary'}
                    onClick={() => selectMode('new')}
                >
                    Add another Teacher
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant={mode === 'self' ? 'primary' : 'secondary'}
                    onClick={() => selectMode('self')}
                >
                    Register myself as a Teacher
                </Button>
            </div>

            {notice && (
                <div className="mt-4 rounded-xl border border-success/30 bg-success/10 px-3.5 py-2.5 text-sm text-success">
                    {notice}
                </div>
            )}

            {generalError && (
                <div className="mt-4 rounded-xl border border-danger/30 bg-danger/10 px-3.5 py-2.5 text-sm text-danger">
                    {generalError}
                </div>
            )}

            {mode === 'new' ? (
                <form onSubmit={handleSubmit} className="mt-6 flex flex-col gap-4">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field
                            label="First name"
                            value={form.first_name}
                            onChange={(v) => update('first_name', v)}
                            error={fieldError('first_name')}
                        />
                        <Field
                            label="Surname"
                            value={form.surname}
                            onChange={(v) => update('surname', v)}
                            error={fieldError('surname')}
                        />
                    </div>

                    <Field
                        label="Middle name (optional)"
                        value={form.middle_name ?? ''}
                        onChange={(v) => update('middle_name', v)}
                        error={fieldError('middle_name')}
                    />

                    <Field
                        label="Email"
                        type="email"
                        value={form.email}
                        onChange={(v) => update('email', v)}
                        error={fieldError('email')}
                    />

                    <PasswordInput
                        label="Password"
                        value={form.password ?? ''}
                        onChange={(v) => update('password', v)}
                        error={fieldError('password')}
                    />

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field
                            label="Contact"
                            value={form.contact}
                            onChange={(v) => update('contact', v)}
                            error={fieldError('contact')}
                        />
                        <Field
                            label="Designation"
                            value={form.designation}
                            onChange={(v) => update('designation', v)}
                            error={fieldError('designation')}
                        />
                    </div>

                    <Field
                        label="Monthly salary (₹)"
                        type="number"
                        value={String(form.monthly_salary)}
                        onChange={(v) => update('monthly_salary', Number(v))}
                        error={fieldError('monthly_salary')}
                    />

                    <div className="mt-2 flex flex-col gap-3 sm:flex-row">
                        <Button type="submit" disabled={saving}>
                            {saving ? 'Saving…' : 'Add Teacher'}
                        </Button>
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={() => navigate('/management/teachers')}
                        >
                            Cancel
                        </Button>
                    </div>
                </form>
            ) : checkingLink ? (
                <p className="mt-6 text-sm text-muted">
                    Checking your Teacher profile…
                </p>
            ) : linkedTeacher ? (
                <div className="mt-6 rounded-xl border border-border bg-white p-4 shadow-sm">
                    <p className="font-medium text-ink2">
                        Teacher profile linked
                    </p>
                    <p className="mt-1 text-sm text-muted">
                        Your Admin account is also registered as a Teacher. Your
                        login email and password are unchanged.
                    </p>
                    <dl className="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-muted">Name</dt>
                            <dd className="font-medium text-ink2">
                                {teacherName}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted">Email</dt>
                            <dd className="font-medium text-ink2">
                                {linkedTeacher.email}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted">Contact</dt>
                            <dd className="font-medium text-ink2">
                                {linkedTeacher.contact}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted">Designation</dt>
                            <dd className="font-medium text-ink2">
                                {linkedTeacher.designation}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted">Monthly salary</dt>
                            <dd className="font-medium text-ink2">
                                ₹{linkedTeacher.monthly_salary}
                            </dd>
                        </div>
                    </dl>
                </div>
            ) : (
                <form
                    onSubmit={handleSelfSubmit}
                    className="mt-6 flex flex-col gap-4"
                >
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field
                            label="First name"
                            value={form.first_name}
                            onChange={(v) => update('first_name', v)}
                            error={fieldError('first_name')}
                        />
                        <Field
                            label="Surname"
                            value={form.surname}
                            onChange={(v) => update('surname', v)}
                            error={fieldError('surname')}
                        />
                    </div>

                    <Field
                        label="Middle name (optional)"
                        value={form.middle_name ?? ''}
                        onChange={(v) => update('middle_name', v)}
                        error={fieldError('middle_name')}
                    />

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field
                            label="Contact"
                            value={form.contact}
                            onChange={(v) => update('contact', v)}
                            error={fieldError('contact')}
                        />
                        <Field
                            label="Designation"
                            value={form.designation}
                            onChange={(v) => update('designation', v)}
                            error={fieldError('designation')}
                        />
                    </div>

                    <Field
                        label="Monthly salary (₹)"
                        type="number"
                        value={String(form.monthly_salary)}
                        onChange={(v) => update('monthly_salary', Number(v))}
                        error={fieldError('monthly_salary')}
                    />

                    <p className="text-xs text-muted">
                        This links a Teacher profile to your existing Admin
                        account. It does not create a new login.
                    </p>

                    <div className="mt-2 flex flex-col gap-3 sm:flex-row">
                        <Button type="submit" disabled={saving}>
                            {saving ? 'Linking…' : 'Register as Teacher'}
                        </Button>
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={() => navigate('/management/teachers')}
                        >
                            Cancel
                        </Button>
                    </div>
                </form>
            )}
        </div>
    );
}

function Field({
    label,
    value,
    onChange,
    error,
    type = 'text',
}: {
    label: string;
    value: string;
    onChange: (v: string) => void;
    error?: string;
    type?: string;
}) {
    return (
        <label className="flex flex-col gap-1.5 text-sm">
            <span className="font-medium text-ink2">{label}</span>
            <input
                type={type}
                value={value}
                onChange={(e) => onChange(e.target.value)}
                className={`input ${
                    error ? 'input-error' : ''
                }`}
            />
            {error && <span className="text-xs text-danger">{error}</span>}
        </label>
    );
}
