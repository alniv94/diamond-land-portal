import { Head, Link } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
export default function ErrorPage({status}:{status:number}) {
 const descriptions:Record<number,string>={403:'This link is invalid, expired, or unavailable to your account.',404:'We couldn’t find that page.',419:'Your session has expired. Please sign in again.',429:'Too many requests. Wait a moment and try again.',500:'We couldn’t complete that request. Please try again shortly.',503:'Your portal is temporarily unavailable. Please try again shortly.'};
 return <main className="error-page"><Head title={String(status)}/><ShieldCheck size={42}/><p className="eyebrow">DIAMOND LAND OWNER PORTAL</p><h1>{status===429?'A moment, please.':'Let’s get you back home.'}</h1><p>{descriptions[status]||'We couldn’t complete that request.'}</p><Link className="button-link" href={status===419?'/login':'/'}>Return to portal</Link><p className="muted">For an expired activation link, contact management to request a new one.</p></main>;
}
