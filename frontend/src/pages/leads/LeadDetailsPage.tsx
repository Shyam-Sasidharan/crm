import { useQuery } from '@tanstack/react-query';
import { Link, useParams } from 'react-router-dom';
import { ArrowLeft } from 'lucide-react';
import { leadsService } from '@/services/leads.service';
import { PageHeader } from '@/components/common/PageHeader';
import { ErrorState } from '@/components/common/ErrorState';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

export default function LeadDetailsPage() { const { id } = useParams(); const query = useQuery({ queryKey: ['lead', id], queryFn: () => leadsService.get(Number(id)), enabled: !!id }); if(query.isError)return <ErrorState onRetry={()=>query.refetch()} />; const lead=query.data; return <div className="space-y-5"><PageHeader title={lead?.display_name || 'Lead details'} description={lead?.lead_number} actions={<Button variant="outline" asChild><Link to="/leads"><ArrowLeft className="mr-2 h-4 w-4" />Back to leads</Link></Button>} />{lead&&<div className="grid gap-5 lg:grid-cols-2"><Card><CardHeader><CardTitle>Overview</CardTitle></CardHeader><CardContent className="grid grid-cols-2 gap-4 text-sm"><div><span className="text-muted-foreground">Company</span><p>{lead.company_name||'—'}</p></div><div><span className="text-muted-foreground">Status</span><p><Badge>{lead.status?.name||'—'}</Badge></p></div><div><span className="text-muted-foreground">Priority</span><p className="capitalize">{lead.priority}</p></div><div><span className="text-muted-foreground">Assigned to</span><p>{lead.assignee?.name||'Unassigned'}</p></div><div><span className="text-muted-foreground">Email</span><p>{lead.email||'—'}</p></div><div><span className="text-muted-foreground">Phone</span><p>{lead.phone||'—'}</p></div></CardContent></Card><Card><CardHeader><CardTitle>Requirements</CardTitle></CardHeader><CardContent className="space-y-3 text-sm"><p>{(lead as LeadWithRequirements).requirement_summary||'No requirements recorded.'}</p><div><span className="text-muted-foreground">Qualification score</span><p>{lead.qualification_score ?? 'Not scored'}</p></div></CardContent></Card></div>}</div>; }
type LeadWithRequirements = { requirement_summary?: string | null };
