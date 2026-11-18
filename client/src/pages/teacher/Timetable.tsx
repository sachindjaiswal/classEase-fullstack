import { useEffect, useState } from 'react';
import { useAuth } from '@/context/AuthContext';
import { getTeacherMe } from '@/api/teachers';
import { getTimetableByClass, getTimetableByTeacher } from '@/api/timetable';
import TimetableView from '@/components/TimetableView';
import type {
    ClassSummary,
    TimetableSlot,
    TimetableByTeacherEntry,
} from '@/types';

export default function TeacherTimetable() {
    const { user } = useAuth();
    const [teacherId, setTeacherId] = useState<number | null>(null);
    const [classes, setClasses] = useState<ClassSummary[]>([]);
    const [classId, setClassId] = useState('');
    const [slots, setSlots] = useState<TimetableSlot[]>([]);
    const [myPeriods, setMyPeriods] = useState<TimetableByTeacherEntry[]>([]);
    const [loading, setLoading] = useState(true);
    const [loadingClass, setLoadingClass] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [classError, setClassError] = useState<string | null>(null);

    useEffect(() => {
        if (!user) return;

        getTeacherMe()
            .then((res) => {
                setTeacherId(res.data.id);
                const assigned = res.data.classes ?? [];
                setClasses(assigned);
                if (assigned.length > 0) {
                    setClassId(String(assigned[0].id));
                }
            })
            .catch(() => setError("Couldn't load your profile."))
            .finally(() => setLoading(false));
    }, [user]);

    useEffect(() => {
        if (teacherId === null) return;
        getTimetableByTeacher(teacherId)
            .then((res) => setMyPeriods(res.data.timetable))
            .catch(() => {});
    }, [teacherId]);

    useEffect(() => {
        if (!classId) {
            setSlots([]);
            return;
        }

        setLoadingClass(true);
        setClassError(null);

        getTimetableByClass(Number(classId))
            .then((res) => setSlots(res.data.timetable))
            .catch(() => setClassError("Couldn't load this class timetable."))
            .finally(() => setLoadingClass(false));
    }, [classId]);

    return (
        <div>
            <div>
                <h1 className="text-2xl font-semibold text-ink2">My Timetable</h1>
                <p className="mt-1 text-sm text-muted">
                    Your teaching schedule and your assigned classes' timetables
                </p>
            </div>

            {loading && <p className="mt-6 text-sm text-muted">Loading...</p>}
            {error && (
                <p className="mt-6 rounded-md bg-danger/10 px-3 py-2 text-sm text-danger">{error}</p>
            )}

            {!loading && classes.length === 0 && (
                <div className="mt-6 card p-10 text-center">
                    <p className="text-sm font-medium text-ink2">No assigned classes</p>
                    <p className="mt-1 text-sm text-muted">
                        Your weekly periods still appear below once they are scheduled.
                    </p>
                </div>
            )}

            {!loading && classes.length > 0 && (
                <div>
                    <label className="mt-6 flex max-w-xs flex-col gap-1.5 text-sm">
                        <span className="font-medium text-ink2">Class</span>
                        <select
                            value={classId}
                            onChange={(e) => setClassId(e.target.value)}
                            className="input"
                        >
                            {classes.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.class_name}
                                </option>
                            ))}
                        </select>
                    </label>

                    {classError && (
                        <p className="mt-4 rounded-md bg-danger/10 px-3 py-2 text-sm text-danger">
                            {classError}
                        </p>
                    )}

                    {loadingClass && <p className="mt-6 text-sm text-muted">Loading timetable...</p>}

                    {!loadingClass && classId && (
                        <div className="mt-5">
                            <TimetableView slots={slots} />
                        </div>
                    )}

                    {!loadingClass && !classId && (
                        <div className="mt-6 card p-10 text-center">
                            <p className="text-sm font-medium text-ink2">
                                Select a class to view its timetable
                            </p>
                        </div>
                    )}
                </div>
            )}

            {!loading && (
                <div className="mt-10">
                    <h2 className="text-sm font-medium text-muted">Your periods this week</h2>
                    <div className="mt-3">
                        <TimetableView slots={myPeriods as TimetableSlot[]} />
                    </div>
                </div>
            )}
        </div>
    );
}
