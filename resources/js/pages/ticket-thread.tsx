import { useEffect, useRef, useState } from 'react';
import type { ChangeEvent, FormEvent, KeyboardEvent } from 'react';
import { Link, useForm } from '@inertiajs/react';
import { useTicketChat } from '@/hooks/use-ticket-chat';
import { ArrowDown, ArrowDownToLine, Building2, ChevronLeft, ChevronRight, FileText, Info, LoaderCircle, LockKeyhole, MessageCircle, Paperclip, Send, Smile, X } from 'lucide-react';
import { Badge, Errors, date } from '@/components/portal-ui';
import type { Page, Ticket, Upload } from '@/types/portal';

type Reply = { id: number; content: string; author: string; created_at: string; uploads: Upload[] };
type ThreadData = { ticket: Ticket; replies: Page<Reply>; uploads: Upload[] };
const emojis = ['😊', '👍', '🙏', '❤️', '👋', '✅', '🏠', '🎉'];
const time = (value: string) => new Intl.DateTimeFormat('en-PH', {
    hour: 'numeric', minute: '2-digit', timeZone: 'Asia/Manila',
}).format(new Date(value));
const day = (value: string) => new Intl.DateTimeFormat('en-PH', {
    year: 'numeric', month: '2-digit', day: '2-digit', timeZone: 'Asia/Manila',
}).format(new Date(value));

function ChatAttachments({ files, onImageLoad }: { files: Upload[]; onImageLoad: () => void }) {
    if (!files.length) return null;

    return <div className="chat-attachments">{files.map(file => (
        <a className="chat-attachment" key={file.id} href={file.download_url} target="_blank" rel="noopener noreferrer" aria-label={'Open attachment: ' + file.file_name}>
            {/\.(jpe?g|png)$/i.test(file.file_name) && <img src={file.download_url} alt={file.file_name} loading="lazy" onLoad={onImageLoad} />}
            <span><FileText size={17} aria-hidden="true" /><span>{file.file_name}</span><ArrowDownToLine size={15} aria-hidden="true" /></span>
        </a>
    ))}</div>;
}

function DraftAttachment({ file, onRemove, disabled }: { file: File; onRemove: () => void; disabled: boolean }) {
    const [preview, setPreview] = useState<string>();

    useEffect(() => {
        if (!file.type.startsWith('image/')) return;
        const url = URL.createObjectURL(file);
        setPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [file]);

    return <div className="chat-draft-file">
        {preview ? <img src={preview} alt="" /> : <FileText size={23} aria-hidden="true" />}
        <span><strong>{file.name}</strong><small>{(file.size / 1024 / 1024).toFixed(1)} MB</small></span>
        <button type="button" className="chat-icon" onClick={onRemove} disabled={disabled} aria-label={'Remove ' + file.name}><X size={15} /></button>
    </div>;
}

export default function TicketThread({ data: d }: { data: ThreadData }) {
    const [threadData, setThreadData] = useState(d);
    const t = threadData.ticket;
    const formState = useForm({ content: '', files: [] as File[] });
    const [isSending, setIsSending] = useState(false);
    const [uploadProgress, setUploadProgress] = useState<{ percentage: number } | null>(null);
    const [messageSent, setMessageSent] = useState(false);
    const form = { ...formState, processing: isSending, progress: uploadProgress, recentlySuccessful: messageSent };
    const [detailsOpen, setDetailsOpen] = useState(() => typeof window !== 'undefined' && window.matchMedia('(min-width: 1101px)').matches);
    const [emojiOpen, setEmojiOpen] = useState(false);
    const [attachmentError, setAttachmentError] = useState('');
    const [showLatest, setShowLatest] = useState(false);
    const threadRef = useRef<HTMLDivElement>(null);
    const textareaRef = useRef<HTMLTextAreaElement>(null);
    const fileRef = useRef<HTMLInputElement>(null);
    const infoRef = useRef<HTMLButtonElement>(null);
    const detailsCloseRef = useRef<HTMLButtonElement>(null);
    const stickToBottom = useRef(true);
    const lastReply = threadData.replies.data.at(-1);
    const isLatestPage = threadData.replies.current_page === threadData.replies.last_page;
    const lastSyncedId = useRef(lastReply?.id ?? 0);
    const refreshRequest = useRef<AbortController | null>(null);

    useEffect(() => {
        setThreadData(d);
        lastSyncedId.current = d.replies.data.at(-1)?.id ?? 0;
        return () => refreshRequest.current?.abort();
    }, [d]);

    function mergeReplies(current: Reply[], incoming: Reply[]): Reply[] {
        return [...new Map([...current, ...incoming].map(reply => [reply.id, reply])).values()]
            .sort((first, second) => first.id - second.id);
    }

    async function refreshReplies(force = false) {
        if (!isLatestPage && !force) return;
        refreshRequest.current?.abort();
        const request = new AbortController();
        refreshRequest.current = request;
        try {
            let hasMore: boolean;
            do {
                const response = await fetch('/tickets/' + t.id + '/replies?after_id=' + lastSyncedId.current, {
                    headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: request.signal,
                });
                if (!response.ok) throw new Error('Unable to refresh messages.');
                const payload = await response.json() as { ticket: Ticket; replies: Reply[]; has_more: boolean };
                if (request.signal.aborted) return;
                setThreadData(current => ({
                    ...current, ticket: payload.ticket,
                    replies: { ...current.replies, data: mergeReplies(current.replies.data, payload.replies),
                        ...(force ? { current_page: current.replies.last_page, next_page_url: null } : {}) },
                }));
                lastSyncedId.current = Math.max(lastSyncedId.current, payload.replies.at(-1)?.id ?? 0);
                hasMore = payload.has_more;
            } while (hasMore);
        } catch (error) {
            if (!request.signal.aborted) console.error('Unable to refresh ticket messages:', error);
        }
    }

    useTicketChat(t.id, () => { void refreshReplies(); });

    function scrollToLatest() {
        const thread = threadRef.current;
        if (thread) thread.scrollTop = thread.scrollHeight;
        stickToBottom.current = true;
        setShowLatest(false);
    }

    useEffect(() => {
        if (stickToBottom.current) scrollToLatest();
    }, [t.id, threadData.replies.current_page, lastReply?.id]);

    useEffect(() => {
        const media = window.matchMedia('(min-width: 1101px)');
        const update = (event: MediaQueryListEvent) => setDetailsOpen(event.matches);
        media.addEventListener('change', update);
        return () => media.removeEventListener('change', update);
    }, []);

    useEffect(() => {
        const textarea = textareaRef.current;
        if (!textarea) return;
        textarea.style.height = '0px';
        textarea.style.height = Math.min(textarea.scrollHeight, 136) + 'px';
    }, [form.data.content]);

    async function sendReply(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!t.can_reply || !form.data.content.trim() || form.processing) return;
        setEmojiOpen(false);
        form.clearErrors();
        setIsSending(true);
        setMessageSent(false);
        const body = new FormData();
        body.append('content', form.data.content.trim());
        form.data.files.forEach(file => body.append('files[]', file));
        try {
            const reply = await new Promise<Reply>((resolve, reject) => {
                const request = new XMLHttpRequest();
                request.open('POST', '/tickets/' + t.id + '/replies');
                request.setRequestHeader('Accept', 'application/json');
                request.setRequestHeader('X-CSRF-TOKEN', document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '');
                request.upload.onprogress = progress => {
                    if (progress.lengthComputable) setUploadProgress({ percentage: Math.round(progress.loaded / progress.total * 100) });
                };
                request.onload = () => {
                    try {
                        const payload = JSON.parse(request.responseText);
                        if (request.status === 201) resolve(payload.reply);
                        else reject(payload);
                    } catch {
                        reject({ message: 'Your session may have expired. Refresh the page and try again.' });
                    }
                };
                request.onerror = () => reject({ message: 'Unable to send your message. Please try again.' });
                request.send(body);
            });
            setThreadData(current => ({ ...current, replies: { ...current.replies, data: mergeReplies(current.replies.data, [reply]) } }));
            if (!isLatestPage) void refreshReplies(true);
            form.reset();
            setMessageSent(true);
            setAttachmentError('');
            if (fileRef.current) fileRef.current.value = '';
            requestAnimationFrame(() => {
                textareaRef.current?.focus();
                scrollToLatest();
            });
        } catch (error) {
            const failure = error as { message?: string; errors?: Record<string, string[]> };
            if (failure.errors) {
                Object.entries(failure.errors).forEach(([field, messages]) => form.setError(field as 'content' | 'files', messages[0]));
            } else {
                form.setError('content', failure.message ?? 'Unable to send your message. Please try again.');
            }
        } finally {
            setIsSending(false);
            setUploadProgress(null);
        }
    }

    function handleKeyDown(event: KeyboardEvent<HTMLTextAreaElement>) {
        if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) {
            event.preventDefault();
            event.currentTarget.form?.requestSubmit();
        }
        if (event.key === 'Escape') setEmojiOpen(false);
    }

    function addFiles(event: ChangeEvent<HTMLInputElement>) {
        const files = Array.from(event.target.files || []);
        event.target.value = '';
        if (!files.length) return;
        const error = form.data.files.length + files.length > 5
            ? 'You can attach up to 5 files per message.'
            : files.some(file => file.size > 10 * 1024 * 1024)
                ? 'Each attachment must be 10 MB or smaller.'
                : files.some(file => !/\.(jpe?g|png|pdf)$/i.test(file.name))
                    ? 'Please choose JPG, PNG, or PDF files.' : '';
        setAttachmentError(error);
        if (!error) {
            form.clearErrors();
            form.setData('files', [...form.data.files, ...files]);
        }
    }

    function addEmoji(emoji: string) {
        const textarea = textareaRef.current;
        const start = textarea?.selectionStart ?? form.data.content.length;
        const end = textarea?.selectionEnd ?? start;
        const content = form.data.content.slice(0, start) + emoji + form.data.content.slice(end);
        if (content.length > 10000) return;
        form.setData('content', content);
        setEmojiOpen(false);
        requestAnimationFrame(() => {
            textarea?.focus();
            textarea?.setSelectionRange(start + emoji.length, start + emoji.length);
        });
    }

    function closeDetails() {
        setDetailsOpen(false);
        infoRef.current?.focus();
    }

    return <div className="ticket-chat-page">
        <div className="chat-page-heading">
            <div><p className="eyebrow">SUPPORT REQUEST #{t.id}</p><h1>{t.subject}</h1><p className="muted">{t.unit} <span aria-hidden="true">·</span> {t.category}</p></div>
            <Badge>{t.status}</Badge>
        </div>

        <div className={'chat-shell' + (detailsOpen ? ' chat-with-details' : '')}>
            <section className="chat-conversation" aria-label="Conversation with management">
                <header className="chat-header">
                    <span className="chat-avatar chat-team-avatar" aria-hidden="true"><Building2 size={22} /></span>
                    <div className="chat-header-copy"><h2>Management team</h2><p>Your property support conversation</p></div>
                    <button ref={infoRef} type="button" className={'chat-icon chat-info-button' + (detailsOpen ? ' is-active' : '')} aria-label="Request details" title="Request details" aria-controls="chat-request-details" aria-expanded={detailsOpen} onClick={() => {
                        if (detailsOpen) closeDetails();
                        else {
                            setDetailsOpen(true);
                            requestAnimationFrame(() => detailsCloseRef.current?.focus());
                        }
                    }}><Info size={21} /></button>
                </header>

                <div className="chat-thread-wrap">
                    <div ref={threadRef} className="chat-thread" role="region" aria-label="Messages" tabIndex={0} onScroll={() => {
                        const thread = threadRef.current;
                        if (!thread) return;
                        stickToBottom.current = thread.scrollHeight - thread.scrollTop - thread.clientHeight < 100;
                        setShowLatest(!stickToBottom.current);
                    }}>
                        {threadData.replies.prev_page_url ? <Link className="chat-history-link" href={threadData.replies.prev_page_url} preserveState preserveScroll><ChevronLeft size={15} />Earlier messages</Link> : <div className="chat-intro">
                            <span className="chat-avatar chat-intro-avatar" aria-hidden="true"><Building2 size={27} /></span>
                            <h3>Management team</h3><p>This is the start of your conversation.<br />We’re here to help with your request.</p>
                        </div>}

                        {threadData.uploads.length > 0 && <div className="chat-request-files"><span>Request attachments</span><ChatAttachments files={threadData.uploads} onImageLoad={() => { if (stickToBottom.current) scrollToLatest(); }} /></div>}

                        {!threadData.replies.data.length && <div className="chat-empty"><MessageCircle size={25} /><p>No messages yet. Send a message to get started.</p></div>}

                        {threadData.replies.data.map((reply, index) => {
                            const own = reply.author === 'Unit owner';
                            const previous = threadData.replies.data[index - 1];
                            const next = threadData.replies.data[index + 1];
                            const newDay = !previous || day(previous.created_at) !== day(reply.created_at);
                            const grouped = !newDay && previous.author === reply.author && new Date(reply.created_at).getTime() - new Date(previous.created_at).getTime() < 5 * 60 * 1000;
                            const endOfGroup = !next || next.author !== reply.author || day(next.created_at) !== day(reply.created_at) || new Date(next.created_at).getTime() - new Date(reply.created_at).getTime() >= 5 * 60 * 1000;

                            return <div key={reply.id}>
                                {newDay && <div className="chat-date"><span>{date(reply.created_at)}</span></div>}
                                <article className={'chat-message ' + (own ? 'chat-message-own' : 'chat-message-team') + (grouped ? ' chat-message-grouped' : '')} aria-label={(own ? 'You' : reply.author) + ', ' + date(reply.created_at) + ' at ' + time(reply.created_at)}>
                                    {!own && <span className={'chat-avatar chat-message-avatar' + (!endOfGroup ? ' chat-avatar-hidden' : '')} aria-hidden="true"><Building2 size={16} /></span>}
                                    <div className="chat-message-content">
                                        {!own && !grouped && <span className="chat-author">{reply.author}</span>}
                                        <div className="chat-bubble" title={date(reply.created_at) + ' at ' + time(reply.created_at)}><p>{reply.content}</p><ChatAttachments files={reply.uploads} onImageLoad={() => { if (stickToBottom.current) scrollToLatest(); }} /></div>
                                        {endOfGroup && <time className="chat-message-time" dateTime={reply.created_at}>{own ? 'You · ' : ''}{time(reply.created_at)}</time>}
                                    </div>
                                </article>
                            </div>;
                        })}

                        {threadData.replies.next_page_url && <Link className="chat-history-link" href={threadData.replies.next_page_url} preserveState preserveScroll>Newer messages<ChevronRight size={15} /></Link>}
                    </div>
                    {!isLatestPage ? <Link className="chat-jump" href={'/tickets/' + t.id} preserveState preserveScroll><ArrowDown size={15} />Jump to latest</Link> : showLatest && <button type="button" className="chat-jump" onClick={scrollToLatest}><ArrowDown size={15} />Jump to latest</button>}
                </div>

                {t.can_reply ? <form className="chat-composer" onSubmit={sendReply} onKeyDown={event => { if (event.key === 'Escape') setEmojiOpen(false); }} aria-label="Send a reply" aria-busy={form.processing}>
                    <Errors errors={form.errors} />
                    {attachmentError && <p className="chat-file-error" role="alert">{attachmentError}</p>}
                    {form.data.files.length > 0 && <div className="chat-draft-files">{form.data.files.map((file, index) => <DraftAttachment key={file.name + file.lastModified + index} file={file} disabled={form.processing} onRemove={() => {
                        form.setData('files', form.data.files.filter((_, i) => i !== index));
                        setAttachmentError('');
                        form.clearErrors();
                    }} />)}</div>}
                    {emojiOpen && <div className="chat-emojis" role="group" aria-label="Choose an emoji">{emojis.map(emoji => <button type="button" key={emoji} onClick={() => addEmoji(emoji)} aria-label={'Insert ' + emoji}>{emoji}</button>)}</div>}
                    <div className="chat-compose-row">
                        <input ref={fileRef} className="sr-only" id="chat-attachments" type="file" multiple accept=".jpg,.jpeg,.png,.pdf" onChange={addFiles} disabled={form.processing} tabIndex={-1} aria-label="Choose attachments" />
                        <button type="button" className="chat-icon" aria-label="Attach files" title="Attach JPG, PNG, or PDF files" onClick={() => fileRef.current?.click()} disabled={form.processing || form.data.files.length >= 5}><Paperclip size={22} /></button>
                        <div className="chat-input-wrap">
                            <label className="sr-only" htmlFor="chat-message">Your message</label>
                            <textarea ref={textareaRef} id="chat-message" placeholder={form.data.files.length ? 'Add a message with your attachment…' : 'Message management…'} rows={1} required maxLength={10000} value={form.data.content} onChange={event => form.setData('content', event.target.value)} onKeyDown={handleKeyDown} disabled={form.processing} aria-describedby="chat-compose-help" />
                            <button type="button" className="chat-icon chat-emoji-toggle" aria-label="Choose emoji" title="Choose emoji" aria-expanded={emojiOpen} onClick={() => setEmojiOpen(!emojiOpen)} disabled={form.processing}><Smile size={21} /></button>
                        </div>
                        <button type="submit" className="chat-send" aria-label={form.processing ? 'Sending message' : 'Send message'} title="Send message" disabled={form.processing || !form.data.content.trim()}>{form.processing ? <LoaderCircle size={21} className="animate-spin" /> : <Send size={21} />}</button>
                    </div>
                    <div className="chat-compose-help" id="chat-compose-help"><span>Enter to send <span aria-hidden="true">·</span> Shift + Enter for a new line</span><span>JPG, PNG, PDF · 5 files, 10 MB each</span></div>
                    {form.recentlySuccessful && <p className="chat-send-status" role="status">Message sent.</p>}
                    {form.progress && <p className="chat-upload-progress" role="status">Uploading attachments… {form.progress.percentage}%</p>}
                </form> : <div className="chat-closed"><LockKeyhole size={20} /><div><strong>This request no longer accepts replies</strong><p>You can still read this conversation. <Link href="/tickets/create">Start a new request</Link> for more help.</p></div></div>}
            </section>

            <aside className="chat-details" id="chat-request-details" hidden={!detailsOpen} aria-label="Request details" onKeyDown={event => { if (event.key === 'Escape') closeDetails(); }}>
                <div className="chat-details-heading"><h2>Request details</h2><button ref={detailsCloseRef} className="chat-icon" type="button" aria-label="Close request details" onClick={closeDetails}><X size={18} /></button></div>
                <div className="chat-details-summary"><span className="chat-avatar chat-details-avatar"><Building2 size={27} /></span><h3>{t.unit}</h3><p>{t.category}</p><Badge>{t.status}</Badge></div>
                <dl className="details"><dt>Request</dt><dd>#{t.id}</dd><dt>Priority</dt><dd>{t.priority || 'Not set'}</dd><dt>Service</dt><dd>{t.service || 'General inquiry'}</dd><dt>Assigned to</dt><dd>{t.assigned_to || 'Management team'}</dd></dl>
                <div className="chat-details-activity"><h3>Request activity</h3><div className="timeline"><p><span />Created {date(t.created_at)}</p>{t.scheduled_at && <p><span />Scheduled {date(t.scheduled_at)}</p>}<p><span />Updated {date(t.updated_at)}</p>{t.closed_at && <p><span />Closed {date(t.closed_at)}</p>}</div></div>
                {t.scheduling_status === 'pending' && <p className="notice">Management will contact you to schedule this service.</p>}
            </aside>
        </div>
    </div>;
}
