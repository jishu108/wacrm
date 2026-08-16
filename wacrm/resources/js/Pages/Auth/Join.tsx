import PrimaryButton from '@/Components/PrimaryButton';
import GuestLayout from '@/Layouts/GuestLayout';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler } from 'react';

type InvitationInfo = {
    ok: boolean;
    reason?: string;
    account_name?: string;
    role?: string;
    expires_at?: string;
};

export default function Join({
    token,
    invitation,
}: {
    token: string;
    invitation: InvitationInfo;
}) {
    const { auth } = usePage().props;
    const { post, processing } = useForm({});

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route('join.redeem', token));
    };

    return (
        <GuestLayout>
            <Head title="Join account" />

            <div className="space-y-4">
                {invitation.ok ? (
                    <>
                        <h1 className="text-xl font-semibold">
                            You're invited to join {invitation.account_name}
                        </h1>
                        <p className="text-sm text-gray-600">
                            as {invitation.role}. This invitation expires{' '}
                            {new Date(invitation.expires_at as string).toLocaleString()}
                            .
                        </p>

                        {auth.user ? (
                            <form onSubmit={submit}>
                                <PrimaryButton disabled={processing}>
                                    Accept invitation
                                </PrimaryButton>
                            </form>
                        ) : (
                            <div className="flex items-center gap-4">
                                <Link
                                    href={route('login')}
                                    className="rounded-md text-sm text-gray-600 underline hover:text-gray-900"
                                >
                                    Sign in
                                </Link>
                                <Link
                                    href={route('register')}
                                    className="rounded-md text-sm text-gray-600 underline hover:text-gray-900"
                                >
                                    Sign up
                                </Link>
                            </div>
                        )}
                    </>
                ) : (
                    <>
                        <h1 className="text-xl font-semibold">
                            {invitation.reason === 'expired'
                                ? 'This invitation has expired.'
                                : invitation.reason === 'used'
                                  ? 'This invitation has already been used.'
                                  : 'This invitation is invalid.'}
                        </h1>
                        <p className="text-sm text-gray-600">
                            Ask the account owner for a new invitation.
                        </p>
                    </>
                )}
            </div>
        </GuestLayout>
    );
}
