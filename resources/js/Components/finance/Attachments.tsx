import { router } from '@inertiajs/react';
import { Camera, Download, FileText, Image as ImageIcon, Paperclip, Trash2 } from 'lucide-react';
import { type ChangeEvent, useRef, useState } from 'react';
import { Button } from '@/Components/ui/Button';
import { useWriting } from '@/hooks/useWriting';
import { Card } from '@/Components/ui/Card';
import { useConfirm } from '@/Components/ui/ConfirmProvider';
import { InfoTip } from '@/Components/ui/InfoTip';
import type { AttachmentFile, AttachmentPanel } from '@/types/finance';
import { formatDate } from '@/utils/finance';

/** Must match Attachment::MAX_KILOBYTES. */
const MAX_BYTES = 10 * 1024 * 1024;

interface Props {
    attachments: AttachmentPanel;
    uploadUrl: string;
    className?: string;
}

function formatSize(bytes: number): string {
    return bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

/**
 * Receipts and reports attached to one record: list, open, download, and (for
 * users who may change the record) upload and remove.
 */
export function Attachments({ attachments, uploadUrl, className = 'mt-3' }: Props) {
    const confirm = useConfirm();
    const writing = useWriting();
    const cameraRef = useRef<HTMLInputElement>(null);
    const fileRef = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const hasCamera = typeof window !== 'undefined' && window.matchMedia('(pointer: coarse)').matches;

    function upload(e: ChangeEvent<HTMLInputElement>) {
        const file = e.target.files?.[0];
        // Cleared so that picking the same file again still fires.
        e.target.value = '';

        if (!file) return;

        if (file.size > MAX_BYTES) {
            setError('The file must be 10 MB or smaller.');

            return;
        }

        setError(null);
        router.post(
            uploadUrl,
            { file },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setUploading(true),
                onError: (errors) => setError(errors.file ?? null),
                onFinish: () => setUploading(false),
            },
        );
    }

    async function remove(file: AttachmentFile) {
        if (await confirm(`Remove "${file.name}"? The file is deleted and cannot be recovered.`, { variant: 'danger', confirmLabel: 'Remove' })) {
            router.delete(route('attachments.destroy', file.id), { preserveScroll: true });
        }
    }

    return (
        <Card className={className}>
            <div className="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div style={{ fontSize: '13px', fontWeight: 600, color: 'var(--af-navy)' }}>
                    Attachments{' '}
                    <InfoTip>
                        Receipts, cashier reports and other proof for this record. JPG, PNG, WEBP, HEIC or PDF, up to 10 MB each, one file at a
                        time.
                    </InfoTip>
                </div>

                {attachments.canManage && (
                    <div className="d-flex gap-2">
                        {hasCamera && (
                            <Button size="sm" leadingIcon={<Camera size={14} />} disabled={uploading} onClick={() => cameraRef.current?.click()}>
                                Take photo
                            </Button>
                        )}
                        <Button
                            size="sm"
                            variant="ghost"
                            leadingIcon={<Paperclip size={14} />}
                            loading={uploading}
                            onClick={() => fileRef.current?.click()}
                        >
                            Add file
                        </Button>
                        <input ref={cameraRef} type="file" accept="image/*" capture="environment" className="d-none" onChange={upload} />
                        <input ref={fileRef} type="file" accept=".jpg,.jpeg,.png,.webp,.heic,.pdf" className="d-none" onChange={upload} />
                    </div>
                )}
            </div>

            {error && (
                <div role="alert" className="mt-2" style={{ fontSize: '13px', color: 'var(--af-danger)' }}>
                    {error}
                </div>
            )}

            {attachments.files.length === 0 ? (
                <div className="mt-2" style={{ fontSize: '13px', color: 'var(--af-label)' }}>
                    No files attached yet.
                </div>
            ) : (
                <ul className="list-unstyled mb-0 mt-2">
                    {attachments.files.map((file) => {
                        const Icon = file.name.toLowerCase().endsWith('.pdf') ? FileText : ImageIcon;

                        return (
                            <li key={file.id} className="d-flex align-items-center gap-2 py-2" style={{ borderTop: '1px solid var(--af-border)' }}>
                                <Icon size={20} style={{ color: 'var(--af-primary)', flexShrink: 0 }} />
                                <div className="flex-grow-1" style={{ minWidth: 0 }}>
                                    {/* Plain links: the response is a file, not an Inertia page. */}
                                    <a
                                        href={route('attachments.show', file.id)}
                                        target={file.opens_in_browser ? '_blank' : undefined}
                                        rel="noreferrer"
                                        className="d-block text-truncate"
                                        style={{ fontSize: '14px' }}
                                    >
                                        {file.name}
                                    </a>
                                    <div style={{ fontSize: '12px', color: 'var(--af-label)' }}>
                                        {[formatSize(file.size), file.uploaded_by, formatDate(file.created_at)].filter(Boolean).join(' · ')}
                                    </div>
                                </div>
                                <a
                                    href={route('attachments.show', { attachment: file.id, download: 1 })}
                                    className="btn btn-sm p-2"
                                    style={{ color: 'var(--af-label)' }}
                                    aria-label={`Download ${file.name}`}
                                >
                                    <Download size={16} />
                                </a>
                                {attachments.canManage && (
                                    <button
                                        type="button"
                                        className="btn btn-sm p-2"
                                        style={{ color: 'var(--af-danger)' }}
                                        disabled={writing}
                                        onClick={() => remove(file)}
                                        aria-label={`Remove ${file.name}`}
                                    >
                                        <Trash2 size={16} />
                                    </button>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
        </Card>
    );
}
