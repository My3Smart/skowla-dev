import { useState } from "react";
import { Link } from "react-router-dom";
import { useMetronic } from "@/portal/useMetronic";
import {
    ArrowLeft,
    ArrowRight,
    Search,
    School,
    CheckCircle,
    Phone,
    Mail,
} from "lucide-react";
import skowlaLogo from "@/assets/landing/skowla-logo.png";

const BLUE = "#1570EF";
const NAVY = "#0B1B4D";

type RegisteredSchool = {
    id: number;
    name: string;
    state: string;
};

// Replace with registered schools from the database later.
const SCHOOLS: RegisteredSchool[] = [];

export default function GetStarted() {
    const ready = useMetronic();
    const [search, setSearch] = useState("");

    const filteredSchools = SCHOOLS.filter((school) =>
        `${school.name} ${school.state}`
            .toLowerCase()
            .includes(search.toLowerCase())
    );

    if (!ready) {
        return (
            <div className="min-vh-100 d-flex flex-center text-muted">
                Memuatkan…
            </div>
        );
    }

    return (
        <div
            className="d-flex flex-column min-vh-100"
            style={{ background: "#fff", color: NAVY }}
        >
            {/* Header */}
            <header className="bg-white shadow-sm">
                <div className="container d-flex align-items-center justify-content-between py-4">
                    <Link to="/">
                        <img
                            src={skowlaLogo}
                            alt="Skowla"
                            style={{ height: 34, width: "auto" }}
                        />
                    </Link>

                    <Link
                        to="/"
                        className="fw-semibold text-decoration-none d-flex align-items-center gap-2"
                        style={{ color: BLUE }}
                    >
                        <ArrowLeft size={16} />
                        Back to Home
                    </Link>
                </div>
            </header>

            {/* Hero */}
            <section
                className="py-15 text-center"
                style={{
                    background: "linear-gradient(90deg,#F3F8FF,#E6F0FF)",
                }}
            >
                <div className="container">
                    <div
                        className="fw-bold fs-8 text-uppercase mb-3"
                        style={{ color: BLUE, letterSpacing: 1.2 }}
                    >
                        Get Started with Skowla
                    </div>

                    <h1
                        className="fw-bolder mb-4"
                        style={{
                            color: NAVY,
                            fontSize: "clamp(2rem,5vw,3rem)",
                        }}
                    >
                        Find Your School
                    </h1>

                    <p className="fs-5 text-gray-600 mb-8">
                        Find your school and start your Skowla journey today.
                    </p>

                    {/* Search Bar */}
                    <div
                        className="position-relative mx-auto"
                        style={{ maxWidth: 600 }}
                    >
                        <Search
                            size={20}
                            className="position-absolute text-gray-500"
                            style={{
                                left: 18,
                                top: "50%",
                                transform: "translateY(-50%)",
                            }}
                        />

                        <input
                            type="text"
                            className="form-control form-control-lg bg-white"
                            placeholder="Search school name or state..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            style={{
                                paddingLeft: 50,
                                borderRadius: 12,
                                border: "1px solid #BFDBFE",
                            }}
                        />
                    </div>
                </div>
            </section>

            {/* Registered Schools */}
            <section className="py-12">
                <div className="container">
                    <div className="d-flex align-items-center justify-content-between mb-6">
                        <h2 className="fw-bolder fs-2 mb-0">
                            Registered Schools
                        </h2>

                        <span className="text-gray-600 fs-7">
                            {filteredSchools.length} schools
                        </span>
                    </div>

                    <div className="row g-5">
                        {filteredSchools.map((school) => (
                            <div
                                key={school.id}
                                className="col-12 col-md-6"
                            >
                                <div
                                    className="rounded-4 p-5 bg-white h-100"
                                    style={{
                                        border: "1px solid #E2E8F0",
                                        boxShadow: "0 4px 15px rgba(0,0,0,.04)",
                                    }}
                                >
                                    <div className="d-flex align-items-center gap-4">
                                        {/* School Icon */}
                                        <div
                                            className="d-flex flex-center rounded-3 flex-shrink-0"
                                            style={{
                                                width: 60,
                                                height: 60,
                                                background: "#DBEAFE",
                                                color: BLUE,
                                            }}
                                        >
                                            <School size={28} />
                                        </div>

                                        {/* School Details */}
                                        <div className="flex-grow-1">
                                            <div className="fw-bold fs-5 mb-1">
                                                {school.name}
                                            </div>

                                            <div className="text-gray-600 fs-7 mb-2">
                                                {school.state}
                                            </div>

                                            <div
                                                className="d-flex align-items-center gap-1 fs-8"
                                                style={{ color: "#16A34A" }}
                                            >
                                                <CheckCircle size={14} />
                                                Registered with Skowla
                                            </div>
                                        </div>

                                        {/* Register Button */}
                                        <Link
                                            to="/register"
                                            className="btn btn-sm fw-bold text-white"
                                            style={{
                                                background: BLUE,
                                                borderRadius: 999,
                                            }}
                                        >
                                            Register
                                            <ArrowRight size={14} className="ms-1" />
                                        </Link>
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>

                    {/* Empty State */}
                    {filteredSchools.length === 0 && (
                        <div className="text-center py-15">
                            <School
                                size={48}
                                className="text-gray-400 mb-4"
                            />

                            <h4 className="fw-bold">
                                No schools found
                            </h4>

                            <p className="text-gray-600">
                                {search
                                    ? "Try searching with a different school name."
                                    : "No registered schools to display."}
                            </p>
                        </div>
                    )}
                </div>
            </section>

            {/* Contact Us */}
            <section id="contact" className="pb-12">
                <div className="container">
                    <div
                        className="rounded-4 p-10 text-center"
                        style={{
                            background:
                                "linear-gradient(90deg,#F3F8FF,#E6F0FF)",
                        }}
                    >
                        <div
                            className="d-flex flex-center rounded-circle mx-auto mb-5"
                            style={{
                                width: 80,
                                height: 80,
                                background: "#DBEAFE",
                                color: BLUE,
                            }}
                        >
                            <School size={38} />
                        </div>

                        <h2 className="fw-bolder fs-2x mb-4">
                            Can't Find Your School?
                        </h2>

                        <p
                            className="text-gray-600 fs-5 mx-auto mb-8"
                            style={{ maxWidth: 600 }}
                        >
                            If your school is not registered with us,
                            contact our team to learn how your school
                            can get started with Skowla.
                        </p>

                        <div className="d-flex flex-wrap justify-content-center gap-3">
                            <a
                                href="tel:0135341977"
                                className="btn fw-bold text-white px-7 d-inline-flex align-items-center justify-content-center gap-2"
                                style={{
                                    background: BLUE,
                                    borderRadius: 999,
                                }}
                            >
                                <Phone size={16} />
                                Contact Us
                            </a>

                            <a
                                href="mailto:my3sssofficial@gmail.com"
                                className="btn fw-bold px-7 d-inline-flex align-items-center justify-content-center gap-2"
                                style={{
                                    color: BLUE,
                                    border: `1.5px solid ${BLUE}`,
                                    borderRadius: 999,
                                }}
                            >
                                <Mail size={16} />
                                Email Us
                            </a>
                        </div>
                    </div>
                </div>
            </section>

            {/* Footer */}
            <footer
                className="mt-auto py-5 text-center"
                style={{ background: "#0A1A47" }}
            >
                <div className="fs-7" style={{ color: "#CBD5E1" }}>
                    &copy; 2026 Skowla. All rights reserved.
                </div>
            </footer>
        </div>
    );
}