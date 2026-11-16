import { Skeleton } from '@/components/ui/skeleton';
export default function PortalLoading(){ return <div className="loading-overlay" role="status" aria-label="Loading page"><Skeleton className="h-5 w-48"/><Skeleton className="h-3 w-72"/><div className="loading-cards">{[1,2,3,4].map(i=><Skeleton key={i} className="h-28 w-full"/>)}</div></div>; }
