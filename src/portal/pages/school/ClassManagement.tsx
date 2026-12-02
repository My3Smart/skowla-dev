import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { AppLayout } from "@/portal/layouts/AppLayout";
import { api } from "@/portal/api";

type SessionName = "morning" | "evening";

interface SchoolSession {
  id: number;
  school_id: number;
  session_name: SessionName;
  start_time: string;
  end_time: string;
  is_active: boolean;
}

interface SessionForm {
  start_time: string;
  end_time: string;
  is_active: boolean;
}

interface ClassManagementData {
  allGrades: string[];
  activatedGrades: string[];
  sessions: SchoolSession[];
  gradeSessions: Record<string, number | null>;
}

export default function ClassManagement() {
  const [allGrades, setAllGrades] = useState<string[]>([]);
  const [activatedGrades, setActivatedGrades] = useState<string[]>([]);
  const [sessions, setSessions] = useState<SchoolSession[]>([]);
  const [gradeSessions, setGradeSessions] = useState<
    Record<string, number | null>
  >({});

  const [newGradeName, setNewGradeName] = useState("");
  const [successMsg, setSuccessMsg] = useState<string | null>(null);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);

  const [savingSession, setSavingSession] =
    useState<SessionName | null>(null);

  const [savingGrade, setSavingGrade] =
    useState<string | null>(null);

  const [sessionForms, setSessionForms] = useState<
    Record<SessionName, SessionForm>
  >({
    morning: {
      start_time: "07:30",
      end_time: "13:00",
      is_active: false,
    },
    evening: {
      start_time: "13:30",
      end_time: "18:30",
      is_active: false,
    },
  });

  useEffect(() => {
    let cancelled = false;

    api<ClassManagementData>("/api/portal/school/class-management")
      .then((res) => {
        if (cancelled) return;

        setAllGrades(res.allGrades ?? []);
        setActivatedGrades(res.activatedGrades ?? []);
        setSessions(res.sessions ?? []);
        setGradeSessions(res.gradeSessions ?? {});

        setSessionForms((prev) => {
          const updated = { ...prev };

          (res.sessions ?? []).forEach((session) => {
            updated[session.session_name] = {
              start_time: session.start_time.slice(0, 5),
              end_time: session.end_time.slice(0, 5),
              is_active: Boolean(session.is_active),
            };
          });

          return updated;
        });
      })
      .catch(() => {
        if (!cancelled) {
          setErrorMsg("Failed to load class management settings.");
        }
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, []);

  function clearMessages() {
    setSuccessMsg(null);
    setErrorMsg(null);
  }

  function updateSession(
    sessionName: SessionName,
    values: Partial<SessionForm>
  ) {
    setSessionForms((prev) => ({
      ...prev,
      [sessionName]: {
        ...prev[sessionName],
        ...values,
      },
    }));
  }

  async function saveSession(sessionName: SessionName) {
    clearMessages();

    const form = sessionForms[sessionName];

    if (!form.start_time || !form.end_time) {
      setErrorMsg("Please enter the session start and end time.");
      return;
    }

    if (form.end_time <= form.start_time) {
      setErrorMsg("End time must be later than start time.");
      return;
    }

    setSavingSession(sessionName);

    try {
      const res = await api<{
        success: string;
        session: SchoolSession;
      }>("/api/portal/school/sessions/save", {
        method: "POST",
        body: {
          session_name: sessionName,
          start_time: form.start_time,
          end_time: form.end_time,
          is_active: form.is_active,
        },
      });

      setSessions((prev) => [
        ...prev.filter((s) => s.session_name !== sessionName),
        res.session,
      ]);

      setSuccessMsg(res.success);
    } catch {
      setErrorMsg("Failed to save school session.");
    } finally {
      setSavingSession(null);
    }
  }

  async function assignGradeSession(
    grade: string,
    sessionId: number | null
  ) {
    clearMessages();
    setSavingGrade(grade);

    try {
      const res = await api<{ success: string }>(
        "/api/portal/school/grades/session",
        {
          method: "POST",
          body: {
            grade_name: grade,
            school_session_id: sessionId,
          },
        }
      );

      setGradeSessions((prev) => ({
        ...prev,
        [grade]: sessionId,
      }));

      setSuccessMsg(res.success);
    } catch {
      setErrorMsg("Failed to assign school session.");
    } finally {
      setSavingGrade(null);
    }
  }

  async function activateGrade(grade: string) {
    clearMessages();

    try {
      await api("/api/portal/school/grades/activate", {
        method: "POST",
        body: { grade_name: grade },
      });

      setActivatedGrades((prev) =>
        prev.includes(grade) ? prev : [...prev, grade]
      );

      setSuccessMsg("Grade activated successfully.");
    } catch {
      setErrorMsg("Failed to activate grade.");
    }
  }

  async function deactivateGrade(grade: string) {
    clearMessages();

    try {
      await api("/api/portal/school/grades/deactivate", {
        method: "POST",
        body: { grade_name: grade },
      });

      setActivatedGrades((prev) =>
        prev.filter((g) => g !== grade)
      );

      setSuccessMsg("Grade deactivated successfully.");
    } catch {
      setErrorMsg("Failed to deactivate grade.");
    }
  }

  async function addGrade(e: React.FormEvent) {
    e.preventDefault();
    clearMessages();

    const gradeName = newGradeName.trim();

    if (!gradeName) return;

    try {
      const res = await api<{ success?: string }>(
        "/api/portal/school/grades/add",
        {
          method: "POST",
          body: { grade_name: gradeName },
        }
      );

      if (res.success) {
        setSuccessMsg(res.success);

        setAllGrades((prev) =>
          prev.includes(gradeName) ? prev : [...prev, gradeName]
        );

        setActivatedGrades((prev) =>
          prev.includes(gradeName) ? prev : [...prev, gradeName]
        );

        setNewGradeName("");
      }
    } catch {
      setErrorMsg("Failed to add grade.");
    }
  }

  const activeSessions = sessions.filter((s) => s.is_active);

  return (
    <AppLayout title="Class Management" role="school">
      <div className="d-flex justify-content-between align-items-center mb-4">
        <h2 className="h4 mb-0">Class Management</h2>

        <small className="text-muted">
          Manage grades, classes and school sessions
        </small>
      </div>

      <div className="py-4 bg-light min-vh-100">
        <div className="container">

          {/* Success Message */}
          {successMsg && (
            <div
              className="alert alert-success alert-dismissible fade show"
              role="alert"
            >
              {successMsg}

              <button
                type="button"
                className="btn-close"
                onClick={() => setSuccessMsg(null)}
              />
            </div>
          )}

          {/* Error Message */}
          {errorMsg && (
            <div
              className="alert alert-danger alert-dismissible fade show"
              role="alert"
            >
              {errorMsg}

              <button
                type="button"
                className="btn-close"
                onClick={() => setErrorMsg(null)}
              />
            </div>
          )}

          {/* School Session Settings */}
          <div className="card shadow-sm rounded-3 p-4 mb-4">
            <div className="mb-4">
              <h5 className="card-title mb-1">
                School Session Settings
              </h5>

              <small className="text-muted">
                Configure session hours for automatic late attendance.
              </small>
            </div>

            <div className="row g-3">
              {(["morning", "evening"] as SessionName[]).map(
                (sessionName) => {
                  const form = sessionForms[sessionName];

                  return (
                    <div
                      className="col-12 col-md-6"
                      key={sessionName}
                    >
                      <div className="card border h-100">
                        <div className="card-body">

                          <div className="d-flex justify-content-between align-items-center mb-4">
                            <h6 className="mb-0">
                              {sessionName === "morning"
                                ? "Morning Session"
                                : "Evening Session"}
                            </h6>

                            <div className="form-check form-switch">
                              <input
                                type="checkbox"
                                className="form-check-input"
                                id={`${sessionName}-active`}
                                checked={form.is_active}
                                disabled={loading}
                                onChange={(e) =>
                                  updateSession(sessionName, {
                                    is_active: e.target.checked,
                                  })
                                }
                              />

                              <label
                                className="form-check-label"
                                htmlFor={`${sessionName}-active`}
                              >
                                Active
                              </label>
                            </div>
                          </div>

                          <div className="row g-3 mb-3">
                            <div className="col-6">
                              <label className="form-label">
                                Start Time
                              </label>

                              <input
                                type="time"
                                className="form-control"
                                value={form.start_time}
                                disabled={loading}
                                onChange={(e) =>
                                  updateSession(sessionName, {
                                    start_time: e.target.value,
                                  })
                                }
                              />
                            </div>

                            <div className="col-6">
                              <label className="form-label">
                                End Time
                              </label>

                              <input
                                type="time"
                                className="form-control"
                                value={form.end_time}
                                disabled={loading}
                                onChange={(e) =>
                                  updateSession(sessionName, {
                                    end_time: e.target.value,
                                  })
                                }
                              />
                            </div>
                          </div>

                          <div className="alert alert-light border py-2">
                            <small className="text-muted">
                              Students checking in after{" "}
                              <strong>{form.start_time}</strong>{" "}
                              will be marked as late.
                            </small>
                          </div>

                          <button
                            type="button"
                            className="btn btn-primary btn-sm w-100"
                            disabled={
                              loading || savingSession !== null
                            }
                            onClick={() => saveSession(sessionName)}
                          >
                            {savingSession === sessionName
                              ? "Saving..."
                              : "Save Session"}
                          </button>

                        </div>
                      </div>
                    </div>
                  );
                }
              )}
            </div>
          </div>

          {/* Available Grades */}
          <div className="card shadow-sm rounded-3 p-4">
            <div className="mb-4">
              <h5 className="card-title mb-1">
                Available Grades
              </h5>

              <small className="text-muted">
                Activate grades and assign their school sessions.
              </small>
            </div>

            {/* Add Grade */}
            <form className="row g-2 mb-4" onSubmit={addGrade}>
              <div className="col-auto">
                <input
                  type="text"
                  className="form-control form-control-sm"
                  placeholder="Add new grade"
                  required
                  value={newGradeName}
                  onChange={(e) =>
                    setNewGradeName(e.target.value)
                  }
                />
              </div>

              <div className="col-auto">
                <button
                  type="submit"
                  className="btn btn-success btn-sm"
                >
                  Add Grade
                </button>
              </div>
            </form>

            <div className="row g-3">
              {loading && (
                <p className="text-muted">Loading...</p>
              )}

              {!loading && allGrades.length === 0 && (
                <p className="text-muted">
                  No grades available.
                </p>
              )}

              {allGrades.map((grade) => {
                const assignedSession = sessions.find(
                  (s) => s.id === gradeSessions[grade]
                );

                return (
                  <div
                    className="col-12 col-sm-6 col-md-4 col-lg-3"
                    key={grade}
                  >
                    <div className="card h-100 border-1 shadow-sm">
                      <div className="card-body d-flex flex-column justify-content-between">

                        <h6 className="card-title">{grade}</h6>

                        {activatedGrades.includes(grade) ? (
                          <div className="d-grid gap-2 mt-2">

                            <span className="badge bg-success mb-2">
                              ✓ Activated
                            </span>

                            {/* Session Assignment */}
                            <div className="mb-2">
                              <label className="form-label small">
                                School Session
                              </label>

                              <select
                                className="form-select form-select-sm"
                                value={gradeSessions[grade] ?? ""}
                                disabled={savingGrade !== null}
                                onChange={(e) =>
                                  assignGradeSession(
                                    grade,
                                    e.target.value
                                      ? Number(e.target.value)
                                      : null
                                  )
                                }
                              >
                                <option value="">
                                  Select Session
                                </option>

                                {assignedSession &&
                                  !assignedSession.is_active && (
                                    <option
                                      value={assignedSession.id}
                                      disabled
                                    >
                                      {assignedSession.session_name ===
                                      "morning"
                                        ? "Morning"
                                        : "Evening"}{" "}
                                      (Inactive)
                                    </option>
                                  )}

                                {activeSessions.map((session) => (
                                  <option
                                    key={session.id}
                                    value={session.id}
                                  >
                                    {session.session_name === "morning"
                                      ? "Morning"
                                      : "Evening"}
                                  </option>
                                ))}
                              </select>
                            </div>

                            {assignedSession &&
                              assignedSession.is_active && (
                                <div className="bg-light rounded p-2 mb-2 text-center">
                                  <small className="text-muted">
                                    {assignedSession.start_time.slice(0, 5)}
                                    {" - "}
                                    {assignedSession.end_time.slice(0, 5)}
                                  </small>
                                </div>
                              )}

                            <button
                              type="button"
                              className="btn btn-outline-danger btn-sm"
                              onClick={() => deactivateGrade(grade)}
                            >
                              Deactivate Grade
                            </button>

                          </div>
                        ) : (
                          <div className="d-grid gap-2 mt-2">
                            <button
                              type="button"
                              className="btn btn-success btn-sm"
                              onClick={() => activateGrade(grade)}
                            >
                              Activate Grade
                            </button>
                          </div>
                        )}

                      </div>
                    </div>
                  </div>
                );
              })}
            </div>

            <hr className="my-4" />

            <div className="text-center">
              <Link
                to="/school/classes/:id/edit"
                className="btn btn-primary rounded-pill"
              >
                Edit Class Names
              </Link>
            </div>
          </div>

        </div>
      </div>
    </AppLayout>
  );
}