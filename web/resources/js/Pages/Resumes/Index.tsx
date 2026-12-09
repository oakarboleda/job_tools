import ResumeHistory, { type SavedResume } from '../../Components/ResumeHistory';
import AppLayout from '../../Layouts/AppLayout';
import Navigation from './Navigation';

export default function Index({ documents }: { documents: SavedResume[] }) {
    return (
        <AppLayout title="Résumés">
            <Navigation active="/resumes" />
            <ResumeHistory documents={documents} />
        </AppLayout>
    );
}
