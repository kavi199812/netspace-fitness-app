import { Navigate, Route, Routes } from 'react-router-dom';
import AppHeader from './AppHeader';
import BottomNav from './BottomNav';
import { useAuth } from './auth';
import LinesBackground from './LinesBackground';
import AddFoodPage from './pages/AddFoodPage';
import AdminPage from './pages/AdminPage';
import GoalsPage from './pages/GoalsPage';
import AssistantPage from './pages/AssistantPage';
import AuthPage from './pages/AuthPage';
import BodyPage from './pages/BodyPage';
import CustomerPage from './pages/CustomerPage';
import CustomersPage from './pages/CustomersPage';
import ExerciseProgressPage from './pages/ExerciseProgressPage';
import FoodLogPage from './pages/FoodLogPage';
import MachinesPage from './pages/MachinesPage';
import MenuPage from './pages/MenuPage';
import OrderIdPage from './pages/OrderIdPage';
import PendingPage from './pages/PendingPage';
import PlanEditorPage from './pages/PlanEditorPage';
import PlanPage from './pages/PlanPage';
import ScanPage from './pages/ScanPage';
import SettingsPage from './pages/SettingsPage';
import SuspendedPage from './pages/SuspendedPage';
import WorkoutPage from './pages/WorkoutPage';
import WorkoutsPage from './pages/WorkoutsPage';
import { Screen } from './ui';

/** Decides which screen a signed-in customer sees, based on their access status. */
function Gate() {
    const { user } = useAuth();

    if (user.is_admin || user.access_status === 'approved') return <MenuPage />;
    if (user.access_status === 'pending') return <PendingPage />;

    return <OrderIdPage />; // 'none' or 'rejected'
}

/** Header, background art and the current page. Every screen (even login) gets the theme toggle. */
export default function App() {
    return (
        <>
            <LinesBackground />
            <AppHeader />
            <Content />
        </>
    );
}

function Content() {
    const { user, loading } = useAuth();

    if (loading) {
        return (
            <Screen title="">
                <p className="text-muted">Loading…</p>
            </Screen>
        );
    }

    if (!user) return <AuthPage />;
    if (!user.is_active) return <SuspendedPage />;

    // Fitness modules are for approved customers; the shop owner only gets the admin pages.
    const hasAccess = !user.is_admin && user.access_status === 'approved';

    return (
        <>
        <Routes>
            <Route path="/" element={<Gate />} />
            <Route path="/food" element={hasAccess ? <FoodLogPage /> : <Navigate to="/" replace />} />
            <Route path="/scan" element={hasAccess ? <ScanPage /> : <Navigate to="/" replace />} />
            <Route path="/add" element={hasAccess ? <AddFoodPage /> : <Navigate to="/" replace />} />
            <Route path="/goals" element={hasAccess ? <GoalsPage /> : <Navigate to="/" replace />} />
            <Route path="/body" element={hasAccess ? <BodyPage /> : <Navigate to="/" replace />} />
            <Route path="/machines" element={hasAccess ? <MachinesPage /> : <Navigate to="/" replace />} />
            <Route path="/assistant" element={hasAccess ? <AssistantPage /> : <Navigate to="/" replace />} />
            <Route path="/plan" element={hasAccess ? <PlanPage /> : <Navigate to="/" replace />} />
            <Route path="/plan/new" element={hasAccess ? <PlanEditorPage /> : <Navigate to="/" replace />} />
            <Route path="/plan/:id/edit" element={hasAccess ? <PlanEditorPage /> : <Navigate to="/" replace />} />
            <Route path="/workouts" element={hasAccess ? <WorkoutsPage /> : <Navigate to="/" replace />} />
            <Route path="/workouts/:id" element={hasAccess ? <WorkoutPage /> : <Navigate to="/" replace />} />
            <Route path="/exercises/:id" element={hasAccess ? <ExerciseProgressPage /> : <Navigate to="/" replace />} />
            <Route path="/admin" element={user.is_admin ? <AdminPage /> : <Navigate to="/" replace />} />
            <Route path="/admin/customers" element={user.is_admin ? <CustomersPage /> : <Navigate to="/" replace />} />
            <Route path="/admin/customers/:id" element={user.is_admin ? <CustomerPage /> : <Navigate to="/" replace />} />
            <Route path="/admin/settings" element={user.is_admin ? <SettingsPage /> : <Navigate to="/" replace />} />
            <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
        {hasAccess && <BottomNav />}
        </>
    );
}
